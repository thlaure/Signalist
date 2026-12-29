import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { useMailPreview } from '../../hooks/useMailTheme';
import { DEFAULT_THEME } from '../../lib/mailTheme';
import LoadingSpinner from '../Common/LoadingSpinner';
import MailFrame from '../MailTheme/MailFrame';

/** What the weekly email looks like, before any site is added. */
export default function ExampleMail() {
  const { t } = useTranslation();
  const [isOpen, setIsOpen] = useState(false);

  return (
    <section className="space-y-3">
      <Button variant="outline" aria-expanded={isOpen} onClick={() => setIsOpen(!isOpen)}>
        {t(isOpen ? 'onboarding.hideExample' : 'onboarding.showExample')}
      </Button>
      {isOpen && <Example />}
    </section>
  );
}

function Example() {
  const { t } = useTranslation();
  const { data, isError } = useMailPreview(DEFAULT_THEME);

  if (isError) return <Alert variant="warning">{t('errors.generic')}</Alert>;

  return data ? (
    <MailFrame title={t('onboarding.example')} html={data} />
  ) : (
    <LoadingSpinner />
  );
}
