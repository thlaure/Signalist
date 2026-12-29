import { useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { useAddSource } from '../../hooks/useDigestMvp';
import type { Sources } from '../../lib/digest';
import { errorMessage } from '../../lib/errors';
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

  const { limit } = sources;
  const isFull = !sources.canAdd;

  const handleSubmit = (event: FormEvent) => {
    event.preventDefault();
    add.mutate(address, { onSuccess: () => setAddress('') });
  };

  return (
    <form onSubmit={handleSubmit} noValidate>
      <FormField
        required
        type="text"
        label={t('sources.address')}
        help={isFull ? t('sources.limitReached', { limit }) : undefined}
        placeholder={t('sources.example')}
        value={address}
        disabled={isFull}
        error={add.error && errorMessage(add.error, t, 'sources.invalidUrl')}
        onChange={(event) => {
          setAddress(event.target.value);
          add.reset();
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
    </form>
  );
}
