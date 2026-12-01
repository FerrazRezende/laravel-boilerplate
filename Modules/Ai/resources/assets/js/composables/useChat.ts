import { ref } from 'vue';
import { __ } from '@/composables/useLang';

// The server accepts 20 earlier turns plus the new message.
const HISTORY_LIMIT = 20;

function xsrfToken(): string {
  const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);

  return match ? decodeURIComponent(match[1]) : '';
}

// crypto.randomUUID exists only in secure contexts, and the dev stack is
// often opened over plain http from another machine.
function newId(): string {
  return crypto.randomUUID?.() ?? `${Date.now().toString(36)}-${Math.random().toString(36).slice(2)}`;
}

export interface ChatMessage {
  role: 'user' | 'assistant';
  content: string;
}

interface AgUiEvent {
  type: string;
  delta?: string;
  message?: string;
}

/**
 * Talks to the assistant over AG-UI.
 *
 * The request body is AG-UI's RunAgentInput and the response is its SSE event
 * stream, read with fetch rather than a client library: a plain text chat needs
 * three event types. History lives here in the browser and is sent with each
 * turn — nothing is persisted server-side.
 */
export function useChat(endpoint: string) {
  const messages = ref<ChatMessage[]>([]);
  const pending = ref(false);
  const error = ref<string | null>(null);
  let threadId = newId();
  let controller: AbortController | null = null;

  async function send(text: string): Promise<void> {
    const content = text.trim();

    if (content === '' || pending.value) {
      return;
    }

    const history = completedTurns(messages.value);

    error.value = null;
    messages.value.push({ role: 'user', content });
    pending.value = true;

    // The reply is appended to as chunks arrive, so the bubble fills in live.
    // It has to be read back from the array: the object pushed in is the raw
    // one, and writing to it bypasses Vue's reactive proxy, so nothing redraws.
    messages.value.push({ role: 'assistant', content: '' });
    const reply = messages.value[messages.value.length - 1];

    const ownController = new AbortController();
    controller = ownController;

    try {
      const response = await fetch(endpoint, {
        method: 'POST',
        signal: ownController.signal,
        headers: {
          'Content-Type': 'application/json',
          // JSON first, so a validation failure answers 422 with a message
          // instead of a redirect to an HTML page.
          Accept: 'application/json, text/event-stream',
          'X-XSRF-TOKEN': xsrfToken(),
        },
        body: JSON.stringify({
          threadId,
          runId: newId(),
          messages: [...history, { role: 'user', content }],
        }),
      });

      if (response.status === 401 || response.status === 419) {
        throw new Error(__('Your session expired. Reload the page and try again.'));
      }

      if (!response.ok || !response.body) {
        throw new Error((await response.json().catch(() => ({})))?.message ?? `HTTP ${response.status}`);
      }

      const finished = await readEvents(response.body, (event) => {
        if (event.type === 'TEXT_MESSAGE_CONTENT') {
          reply.content += event.delta ?? '';
        }

        if (event.type === 'RUN_ERROR') {
          throw new Error(event.message ?? __('The assistant did not reply. Check the provider key and the logs.'));
        }
      });

      // A stream that closes without RUN_FINISHED never reached the provider
      // (or lost the connection to it), and a run that finishes without a word
      // (a content filter, say) would leave a blank bubble that every later
      // request then sends back as an empty turn.
      if (!finished || reply.content === '') {
        throw new Error(__('The assistant did not reply. Check the provider key and the logs.'));
      }
    } catch (e) {
      // reset() already cleared the conversation this call belonged to.
      if (controller !== ownController) {
        return;
      }

      if (e instanceof DOMException && e.name === 'AbortError') {
        // A cancelled reply keeps what had already arrived.
        if (reply.content === '') {
          messages.value.pop();
        }

        return;
      }

      error.value = e instanceof Error ? e.message : String(e);
      messages.value.pop();
    } finally {
      if (controller === ownController) {
        pending.value = false;
        controller = null;
      }
    }
  }

  function cancel(): void {
    controller?.abort();
  }

  function reset(): void {
    cancel();
    controller = null;
    pending.value = false;
    messages.value = [];
    error.value = null;
    threadId = newId();
  }

  return { messages, pending, error, send, cancel, reset };
}

/**
 * The earlier turns worth sending back: a user message that never got a reply
 * (the send failed or was cancelled) is left out, so turns keep alternating and
 * the window can never start on an assistant message.
 */
function completedTurns(all: ChatMessage[]): ChatMessage[] {
  const turns = all.filter((message, i) =>
    message.role === 'user' ? all[i + 1]?.role === 'assistant' : all[i - 1]?.role === 'user',
  );
  const recent = turns.slice(-HISTORY_LIMIT);

  return recent[0]?.role === 'assistant' ? recent.slice(1) : recent;
}

/** Feeds every event of an SSE body to `onEvent`; resolves whether RUN_FINISHED arrived. */
async function readEvents(body: ReadableStream<Uint8Array>, onEvent: (event: AgUiEvent) => void): Promise<boolean> {
  const reader = body.getReader();
  const decoder = new TextDecoder();
  let buffer = '';
  let finished = false;

  for (;;) {
    const { done, value } = await reader.read();

    if (done) {
      return finished;
    }

    buffer += decoder.decode(value, { stream: true });

    // SSE frames are separated by a blank line; each carries one event as JSON.
    const frames = buffer.split('\n\n');
    buffer = frames.pop() ?? '';

    for (const frame of frames) {
      for (const line of frame.split('\n')) {
        if (!line.startsWith('data:')) {
          continue;
        }

        const event = parseEvent(line.slice(5).trim());

        if (event === null) {
          continue;
        }

        finished ||= event.type === 'RUN_FINISHED';
        onEvent(event);
      }
    }
  }
}

function parseEvent(payload: string): AgUiEvent | null {
  try {
    return JSON.parse(payload) as AgUiEvent;
  } catch {
    // A frame we cannot parse is not worth breaking the reply over.
    return null;
  }
}
