import { computed } from 'vue'
import { usePage, useHttp, router } from '@inertiajs/vue3'

export interface LocaleOption {
  code: string
  label: string
  flag: string
}

export function useLang() {
  const page = usePage()

  const locale = computed(() => (page.props.locale as string) || 'pt')

  const translations = computed(() => {
    return (page.props.translations || {}) as Record<string, string>
  })

  const availableLocales: LocaleOption[] = [
    { code: 'pt', label: 'Português', flag: '🇧🇷' },
    { code: 'en', label: 'English', flag: '🇺🇸' },
    { code: 'es', label: 'Español', flag: '🇪🇸' },
  ]

  const localeHttp = useHttp({ locale: '' })

  const setLocale = (newLocale: string) => {
    localeHttp.locale = newLocale

    const url = page.props.auth?.user
      ? route('profile.locale.update')
      : route('locale.set')

    localeHttp.patch(url, {
      onSuccess: () => router.reload(),
    })
  }

  const currentLocale = computed(() =>
    availableLocales.find((l) => l.code === locale.value)
  )

  return {
    locale,
    translations,
    availableLocales,
    currentLocale,
    setLocale,
  }
}

// `__` and `transChoice` live in utils/lang: that is the copy app.js registers
// as the global template helper, so re-exporting keeps one implementation
// while both import paths in the codebase keep working.
export { __, transChoice, type TranslationParams } from '@/utils/lang'
