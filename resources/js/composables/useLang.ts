import { computed, watchEffect } from 'vue'
import { usePage, useHttp, router } from '@inertiajs/vue3'

export interface LocaleOption {
  code: string
  label: string
  flag: string
}

const localeCatalog: Record<string, Omit<LocaleOption, 'code'>> = {
  pt: { label: 'Português', flag: '🇧🇷' },
  en: { label: 'English', flag: '🇺🇸' },
  es: { label: 'Español', flag: '🇪🇸' },
}

export function useLang() {
  const page = usePage()

  const locale = computed(() => (page.props.locale as string) || 'en')

  const translations = computed(() => {
    return (page.props.translations || {}) as Record<string, string>
  })

  const availableLocales = computed<LocaleOption[]>(() => {
    const codes = (page.props.locales as string[] | undefined) ?? Object.keys(localeCatalog)

    return codes.map((code) => ({
      code,
      label: localeCatalog[code]?.label ?? code,
      flag: localeCatalog[code]?.flag ?? '',
    }))
  })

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
    availableLocales.value.find((option) => option.code === locale.value)
  )

  watchEffect(() => {
    if (typeof document !== 'undefined') {
      document.documentElement.lang = locale.value
    }
  })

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
