import { useState, type FormEvent } from 'react';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Stack from '@mui/material/Stack';
import TextField from '@mui/material/TextField';
import { useTranslation } from 'react-i18next';
import { useAddSource } from '../../hooks/useDigestMvp';
import { activeSources, type Sources } from '../../lib/digest';
import { errorMessage } from '../../lib/errors';
import { normalizeSourceUrl } from '../../lib/sourceUrl';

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
    <Box component="form" onSubmit={handleSubmit} noValidate>
      <Stack
        direction={{ xs: 'column', sm: 'row' }}
        spacing={2}
        alignItems={{ sm: 'flex-start' }}
      >
        <TextField
          fullWidth
          required
          type="text"
          label={t('sources.address')}
          value={address}
          disabled={isFull}
          error={isInvalid}
          helperText={
            isFull ? t('sources.limitReached', { limit }) : t('sources.example')
          }
          onChange={(event) => {
            setAddress(event.target.value);
            setIsInvalid(false);
          }}
          slotProps={{
            htmlInput: {
              maxLength: 2048,
              inputMode: 'url',
              autoCapitalize: 'none',
              autoCorrect: 'off',
              spellCheck: false,
            },
          }}
        />
        <Button
          type="submit"
          variant="contained"
          disabled={!address.trim() || isFull}
          loading={add.isPending}
          sx={{ minHeight: 56, px: 4 }}
        >
          {t('sources.add')}
        </Button>
      </Stack>
      {error && (
        <Alert severity="error" role="alert" sx={{ mt: 2 }}>
          {error}
        </Alert>
      )}
    </Box>
  );
}
