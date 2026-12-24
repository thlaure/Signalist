import { useEffect } from 'react';
import i18n, { setLocale } from '../i18n';
import { usePrivacy } from './usePrivacy';

/** Once signed in, the language saved on the account (also used for emails) wins over the browser's. */
export function useAccountLocale(): void {
  const { profile } = usePrivacy();
  const locale = profile.data?.locale;

  useEffect(() => {
    if (locale && locale !== i18n.language) {
      void setLocale(locale);
    }
  }, [locale]);
}
