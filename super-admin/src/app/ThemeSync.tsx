import { useEffect } from 'react'
import { useTranslation } from 'react-i18next'
import { useUi } from '@/state/ui'

export function ThemeSync() {
  const theme = useUi((state) => state.theme)
  const locale = useUi((state) => state.locale)
  const { i18n } = useTranslation()

  useEffect(() => {
    const media = window.matchMedia('(prefers-color-scheme: dark)')
    const apply = () => {
      const dark = theme === 'dark' || (theme === 'system' && media.matches)
      document.documentElement.classList.toggle('dark', dark)
    }
    apply()
    media.addEventListener('change', apply)
    return () => media.removeEventListener('change', apply)
  }, [theme])

  useEffect(() => {
    void i18n.changeLanguage(locale)
    document.documentElement.lang = locale
  }, [i18n, locale])

  return null
}
