import i18n from 'i18next';
import { initReactI18next } from 'react-i18next';
import { detectLocale, LANGUAGE_STORAGE_KEY, type Locale } from '../lib/locale';
import en from './locales/en.json';
import fr from './locales/fr.json';

const initialLocale = detectLocale();

i18n.use(initReactI18next).init({
  resources: {
    en: { translation: en },
    fr: { translation: fr },
  },
  lng: initialLocale,
  fallbackLng: 'en',
  interpolation: {
    escapeValue: false,
  },
});

function rememberLocale(locale: string) {
  localStorage.setItem(LANGUAGE_STORAGE_KEY, locale);
  document.documentElement.lang = locale;
}

rememberLocale(initialLocale);
i18n.on('languageChanged', rememberLocale);

export async function setLocale(locale: Locale): Promise<void> {
  await i18n.changeLanguage(locale);
}

export default i18n;
