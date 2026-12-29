import { useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { usePrivacy } from '../../hooks/usePrivacy';
import type { useSupport } from '../../hooks/useSupport';
import { errorMessage } from '../../lib/errors';
import TextArea from '../Common/TextArea';

interface ContactFormProps {
  contact: ReturnType<typeof useSupport>['contact'];
}

export default function ContactForm({ contact }: ContactFormProps) {
  const { t } = useTranslation();
  const { data } = usePrivacy().profile;
  const [message, setMessage] = useState('');

  const handleSubmit = (event: FormEvent) => {
    event.preventDefault();
    if (message.trim()) {
      contact.mutate(message.trim(), { onSuccess: () => setMessage('') });
    }
  };

  return (
    <form onSubmit={handleSubmit} className="space-y-4">
      <TextArea
        label={t('help.message')}
        help={data && t('help.contactHelp', { email: data.email })}
        required
        maxLength={3000}
        value={message}
        onChange={(event) => setMessage(event.target.value)}
      />
      {contact.isError && (
        <Alert variant="destructive">
          {errorMessage(contact.error, t, 'help.contactFailed')}
        </Alert>
      )}
      {contact.isSuccess && (
        <Alert variant="success" role="status">
          {t('help.contactSent')}
        </Alert>
      )}
      <Button type="submit" variant="outline" loading={contact.isPending}>
        {t('help.contactSend')}
      </Button>
    </form>
  );
}
