import { createInstance } from 'i18next';
import { initReactI18next } from 'react-i18next';

import { resources, type LocaleCode } from '@/i18n/resources';

function options(locale: LocaleCode) {
  return {
    resources: {
      en: { translation: resources.en },
      hi: { translation: resources.hi },
      gu: { translation: resources.gu },
    },
    lng: locale,
    fallbackLng: 'en' as const,
    interpolation: { escapeValue: false },
    returnNull: false,
    react: { useSuspense: false },
  };
}

export async function createI18n(locale: LocaleCode) {
  const instance = createInstance();
  await instance.use(initReactI18next).init(options(locale));
  return instance;
}

const shared = createInstance();
void shared.use(initReactI18next).init(options('en'));

export default shared;
