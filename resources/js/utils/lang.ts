import { usePage } from '@inertiajs/vue3'

export type TranslationParams = Record<string, string | number>

/**
 * Translate a key using the current locale's translations.
 * @param key - The translation key (original string)
 * @param params - Optional parameters to replace in the translation
 * @returns The translated string or the key if not found
 */
export function __(key: string, params?: TranslationParams): string {
  const page = usePage()
  const translations = (page.props.translations || {}) as Record<string, string>

  const translated = translations[key]

  if (!translated) {
    return key
  }

  // Replace parameters :name → actual value
  if (params) {
    return replaceParams(translated, params)
  }

  return translated
}

/**
 * Translate a key with pluralization support.
 * @param key - The translation key
 * @param count - The count to determine pluralization
 * @param params - Optional parameters to replace
 * @returns The translated string for the count
 */
export function transChoice(key: string, count: number, params?: TranslationParams): string {
  const page = usePage()
  const translations = (page.props.translations || {}) as Record<string, string>
  const translated = translations[key]

  if (!translated) {
    return key
  }

  const parts = translated.split('|')

  if (parts.length === 1) {
    return replaceParams(parts[0], params)
  }

  // Laravel's explicit ranges win when present: {0}, [2,*], [1,3].
  for (const part of parts) {
    const match = part.match(/^\s*(?:\{([^}]+)\}|\[([^\]]+)\])\s*([\s\S]*)$/)

    if (match) {
      const [min, max] = (match[1] ?? match[2]).split(',').map((value) => value.trim())
      if (countMatches(count, min, max)) {
        return replaceParams(match[3], params)
      }
    }
  }

  // Bare "singular|plural" is the common case.
  return replaceParams(count === 1 ? parts[0] : (parts[1] ?? parts[0]), params)
}

function countMatches(count: number, min: string, max?: string): boolean {
  const from = Number(min)

  if (max === undefined) {
    return count === from
  }

  return count >= from && (max === '*' || count <= Number(max))
}

function replaceParams(text: string, params?: TranslationParams): string {
  if (!params) return text

  return text.replace(/:(\w+)/g, (_match, paramKey) => {
    const value = params[paramKey]

    return value === undefined || value === null ? `:${paramKey}` : value.toString()
  })
}
