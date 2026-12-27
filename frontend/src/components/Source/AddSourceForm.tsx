import { useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { useAddSource } from '../../hooks/useDigestMvp';
import { activeSources, type Sources } from '../../lib/digest';
import { errorMessage } from '../../lib/errors';
import { normalizeSourceUrl } from '../../lib/sourceUrl';
import FormField from '../Common/FormField';

interface AddSourceFormProps {
  sources: Sources;
  /** Set to add to the sources of a team. */
  teamId?: string;
}

export default function AddSourceForm({ sources, teamId }: AddSourceFormProps) {
  const { t } = useTranslation();
  const add = useAddSource(teamId);
  const [address, setAddress] = useState('');
  const [isInvalid, setIsInvalid] = useState(false);

  const { limit } = sources;
  const isFull = activeSources(sources.items).length >= limit;
  const refusal = add.error && errorMessage(add.error, t, 'sources.invalidUrl');
  const error = isInvalid ? t('sources.invalidUrl') : refusal;

  const handleSubmit = (event: FormEvent) => {
    event.preventDefault();

    const url = normalizeSourceUrl(address);
    setIsInvalid(url === null);
    add.reset();
    if (url) add.mutate(url, { onSuccess: () => setAddress('') });
  };

  return (
    <form onSubmit={handleSubmit} noValidate className="space-y-3">
      <FormField
        required
        type="text"
        label={t('sources.address')}
        help={isFull ? t('sources.limitReached', { limit }) : undefined}
        placeholder={t('sources.example')}
        value={address}
        disabled={isFull}
        aria-invalid={isInvalid || undefined}
        onChange={(event) => {
          setAddress(event.target.value);
          setIsInvalid(false);
        }}
        maxLength={2048}
        inputMode="url"
        autoCapitalize="none"
        autoCorrect="off"
        spellCheck={false}
        action={
          <Button
            type="submit"
            disabled={!address.trim() || isFull}
            loading={add.isPending}
          >
            {t('sources.add')}
          </Button>
        }
      />
      {error && <Alert variant="destructive">{error}</Alert>}
    </form>
  );
}
