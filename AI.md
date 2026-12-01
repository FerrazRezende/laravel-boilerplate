# Assistente de IA

O módulo opcional **Ai** traz o [Laravel AI SDK](https://laravel.com/docs/ai-sdk)
já configurado, com dois chats prontos: um balão flutuante no app autenticado e
um chat na landing page. Preencheu uma key de provider no `.env`, funciona.

Ele só existe no projeto se ele foi criado com `boilerplate new --ai`.

## Ligando

```bash
# .env
AI_DEFAULT=anthropic
ANTHROPIC_API_KEY=sk-ant-...
```

`AI_DEFAULT` escolhe com qual provider o assistente fala; o `config/ai.php`
lista todos os suportados (OpenAI, Gemini, Groq, Mistral, Bedrock, Ollama e
outros). Sem key, os dois chats informam que não estão configurados — não
quebram, não devolvem 500.

Depois de mexer no `.env`: `docker compose restart app horizon reverb`. Um
`make octane-reload` não relê o `.env`.

## As duas portas

| | Balão no app | Chat na landing |
|---|---|---|
| Rota | `POST /ai/chat` | `POST /ai/public-chat` |
| Quem alcança | Usuário autenticado | Qualquer visitante |
| Gate | `auth` + flag `ai` | Presença da key |
| Throttle | 30/min | **5/min por IP** |
| Histórico enviado | Completo (até 20 turnos) | Últimos 6 turnos, até 6.000 caracteres |
| Tamanho da resposta | 1.024 tokens | 512 tokens |
| Teto diário | — | **500 respostas por dia, somando todos os visitantes** |

### Por que o chat público não usa a flag `ai`

Porque as feature flags deste projeto resolvem **por usuário** — o
`Feature::define()` recebe um `User`, e as estratégias de rollout (percentual,
lista de usuários, bypass de admin) só fazem sentido com alguém na frente.
Visitante não tem usuário, então o gate recusaria todo mundo.

Pelo mesmo motivo a landing page não pode consultar `activeFeatures`: essa prop
só é preenchida quando há usuário. Quem diz se o chat aparece é a prop
`aiEnabled`, calculada no `HandleInertiaRequests` a partir da key configurada.

O balão do app, esse sim, usa `feature:ai` normalmente — ali há usuário, e
liga/desliga pela tela `/system/features`.

## O agente

`Modules/Ai/app/Agents/Assistant.php`. É uma classe com `instructions()` — a
persona e o escopo — e `messages()`, o histórico da conversa.

```php
$chat = AgentUserInteraction::chat($request->validated());

return (new Assistant($chat->history()))
    ->stream($chat)
    ->usingProtocol($chat->protocol());
```

A resposta sai como **Server-Sent Events no protocolo
[AG-UI](https://docs.ag-ui.com)**, que o próprio SDK implementa. O corpo da
requisição também é o do AG-UI: `threadId`, `runId` e `messages`, a conversa
inteira terminando na mensagem nova do usuário. O frontend consome com `fetch`
puro, sem pacote npm. Para trocar de modelo, os atributos do SDK resolvem:

```php
#[Provider(Lab::Anthropic)]
#[Model('claude-sonnet-5')]
class Assistant implements Agent { /* … */ }
```

## Histórico: no navegador, não no banco

O SDK traz um concern `RemembersConversations` que persiste a conversa em duas
tabelas. Aqui o histórico fica no navegador e viaja junto em cada turno.

**Por quê.** O chat público não tem usuário em quem pendurar uma conversa, e
persistir exigiria publicar as migrations do pacote em `database/migrations` —
um diretório compartilhado, o que tornaria este módulo bem mais difícil de
remover limpo. Manter os dois caminhos sem estado deixa o módulo uma folha.

**O custo.** A conversa se perde ao recarregar a página.

**Como trocar**, se o seu projeto quiser histórico persistente no chat
autenticado: publique as migrations do pacote, use o concern
`RemembersConversations` no agente e passe a guardar o `conversationId`. Vale
lembrar do aviso da doc do SDK: `continue()` **não** verifica se a conversa
pertence a quem está pedindo — autorize antes.

## O que protege a porta pública

Um agente exposto a visitante é uma forma de alguém gastar a sua conta de API,
e a doc do SDK diz explicitamente que ele não traz proteção nenhuma para esse
caso. O que existe aqui:

- **Throttle de 5 requests por minuto por IP** na rota. Só funciona porque
  `bootstrap/app.php` confia nos proxies da rede privada; sem isso, o IP de
  todo visitante seria o do nginx e o limite viraria um só para o site inteiro.
- **Teto diário global** (`ai.assistant.public_daily_limit`, padrão 500).
  Throttle por IP não segura quem usa muitos endereços; este segura. Passando
  dele, a rota responde 429 até a janela de 24 h virar.
- **Teto de tokens por resposta** (`ai.assistant.max_tokens` e
  `public_max_tokens`), lido pelo SDK via `Assistant::maxTokens()`.
- **Conversa validada e limitada** — no máximo 20 mensagens mais a nova, papel restrito a
  `user`/`assistant` e tamanho máximo por mensagem. O histórico vem do
  navegador, então não é confiável: sem o limite de papel, dava para injetar
  uma mensagem `system` e reescrever as instruções do agente.
- **Só os últimos 6 turnos, até 6.000 caracteres no total**, vão para o
  provider no caminho público, o que limita o tamanho de cada chamada.
- **Instruções escopadas ao produto**, com ordem explícita de recusar o que
  não tem a ver com a aplicação.

Isso reduz o risco, não elimina. Para um projeto com tráfego real, considere
também um teto de gasto no painel do provider.

## Um detalhe que engana

O provider é chamado **depois** que os headers da resposta já foram enviados —
é streaming. Então uma key inválida não vira um erro HTTP: vira um `200` cujo
stream traz um evento `RUN_ERROR` com uma mensagem genérica (a exceção real vai
para o log do servidor, não para o navegador).

O cliente mostra esse erro em vez de deixar um balão em branco na tela. Se você
mexer no `useChat.ts`, mantenha o tratamento do `RUN_ERROR`.

## Testando sem gastar

```php
Ai::fakeAgent(Assistant::class, ['Resposta de mentira.']);
```

É o que o `Modules/Ai/tests/Feature/ChatTest.php` faz. Nenhum teste deste
projeto chama uma API de verdade.

## Removendo

Se o projeto foi criado com `--ai` e você mudou de ideia:

```bash
php scripts/remove-feature.php Ai
composer remove laravel/ai
```

Isso apaga o módulo, os dois chats, a prop `aiEnabled`, o `config/ai.php` e o
bloco de keys do `.env`.
