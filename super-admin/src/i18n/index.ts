import i18n, { type BackendModule, type ResourceKey } from 'i18next'
import { initReactI18next } from 'react-i18next'
import { en } from '@/i18n/locales/en'

// English is built in; Hindi and Gujarati are fetched the first time someone chooses them.
const others: Record<string, () => Promise<ResourceKey>> = {
  hi: () => import('@/i18n/locales/hi').then((module) => module.hi),
  gu: () => import('@/i18n/locales/gu').then((module) => module.gu),
}

const backend: BackendModule = {
  type: 'backend',
  init: () => {},
  read: (language, _namespace, done) => {
    const load = others[language]
    if (!load) return done(null, {})
    load().then((messages) => done(null, messages), (error: Error) => done(error, false))
  },
}

void i18n.use(backend).use(initReactI18next).init({
  resources: { en: { translation: en } },
  partialBundledLanguages: true,
  lng: 'en',
  fallbackLng: 'en',
  interpolation: { escapeValue: false },
})

export { i18n }
