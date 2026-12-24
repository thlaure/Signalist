import { useState, type FormEvent } from 'react';
import {
  Alert,
  Box,
  Button,
  Divider,
  FormControlLabel,
  MenuItem,
  Stack,
  Switch,
  TextField,
  Typography,
} from '@mui/material';
import { useTranslation } from 'react-i18next';
import PageTitle from '../components/Common/PageTitle';
import LoadingSpinner from '../components/Common/LoadingSpinner';
import { usePrivacy } from '../hooks/usePrivacy';
import { useAuth } from '../hooks/useAuth';
import { ConsentSwitches } from '../components/Digest/DigestConsents';
import AgentKeys from '../components/Agent/AgentKeys';
import { errorMessage } from '../lib/errors';
import type { Locale } from '../lib/locale';

export default function SettingsPage() {
  const { t } = useTranslation();
  const { logout } = useAuth();
  const { profile, change, remove, download } = usePrivacy();
  const [password, setPassword] = useState('');
  const [confirmDelete, setConfirmDelete] = useState(false);
  const data = profile.data;
  const error = profile.error || change.error || download.error;

  const exportData = async () => {
    const result = await download.mutateAsync();
    const url = URL.createObjectURL(new Blob([JSON.stringify(result, null, 2)], { type: 'application/json' }));
    const anchor = document.createElement('a');
    anchor.href = url;
    anchor.download = 'signalist-export.json';
    anchor.click();
    URL.revokeObjectURL(url);
  };

  const saveName = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    const value = new FormData(event.currentTarget).get('displayName');
    change.mutate({
      type: 'profile',
      displayName: typeof value === 'string' ? value : '',
    });
  };

  const cancelDelete = () => {
    remove.reset();
    setConfirmDelete(false);
    setPassword('');
  };

  return (
    <Stack spacing={3} sx={{ maxWidth: 720, mx: 'auto' }}>
      <PageTitle title={t('settings.title')} />
      <Typography variant="h4" component="h1">
        {t('settings.title')}
      </Typography>
      {error && (
        <Alert severity="error">
          {errorMessage(error, t, 'settings.failed')}
        </Alert>
      )}
      {profile.isPending && <LoadingSpinner />}
      {data && (
        <>
          <Typography sx={{ overflowWrap: 'anywhere' }}>{data.email}</Typography>
          <Box component="form" key={data.displayName} onSubmit={saveName}>
            <Stack direction={{ xs: 'column', sm: 'row' }} spacing={2}>
              <TextField
                name="displayName"
                label={t('settings.displayName')}
                defaultValue={data.displayName}
                autoComplete="name"
                slotProps={{ htmlInput: { maxLength: 100 } }}
                fullWidth
              />
              <Button type="submit" disabled={change.isPending}>
                {t('common.save')}
              </Button>
            </Stack>
          </Box>
          <TextField
            select
            label={t('settings.language')}
            helperText={t('settings.languageHelp')}
            value={data.locale}
            disabled={change.isPending}
            onChange={(event) =>
              change.mutate({
                type: 'profile',
                displayName: data.displayName,
                locale: event.target.value as Locale,
              })
            }
          >
            <MenuItem value="en" lang="en">
              English
            </MenuItem>
            <MenuItem value="fr" lang="fr">
              Français
            </MenuItem>
          </TextField>
          <Divider />
          <Typography variant="h6" component="h2">
            {t('settings.privacy')}
          </Typography>
          <Typography color="text.secondary">
            {t('settings.consentHelp')}
          </Typography>
          <ConsentSwitches
            purposes={['external_ai', 'newsletter']}
            profile={data}
            change={change}
          />
          <div>
            <FormControlLabel
              label={t('settings.restrict')}
              control={
                <Switch
                  checked={data.processingRestricted}
                  disabled={change.isPending}
                  onChange={(_, restricted) =>
                    change.mutate({ type: 'restrict', restricted })
                  }
                  slotProps={{
                    input: {
                      role: 'switch',
                      'aria-describedby': 'restrict-help',
                    },
                  }}
                />
              }
            />
            <Typography
              id="restrict-help"
              variant="body2"
              color="text.secondary"
            >
              {t('settings.restrictHelp')}
            </Typography>
          </div>
          <Button
            variant="outlined"
            disabled={download.isPending}
            onClick={() => void exportData().catch(() => undefined)}
          >
            {t('settings.export')}
          </Button>
          <Divider />
          <AgentKeys />
          <Divider />
          <Typography variant="h6" component="h2" color="error">
            {t('settings.deleteTitle')}
          </Typography>
          <Typography>{t('settings.deleteHelp')}</Typography>
          {confirmDelete ? (
            <Stack spacing={2}>
              <TextField
                label={t('settings.password')}
                type="password"
                autoComplete="current-password"
                value={password}
                onChange={(event) => setPassword(event.target.value)}
              />
              {remove.error && (
                <Alert severity="error">
                  {errorMessage(remove.error, t, 'settings.deleteFailed')}
                </Alert>
              )}
              <Button
                variant="contained"
                color="error"
                disabled={!password || remove.isPending}
                onClick={() => remove.mutate(password, { onSuccess: logout })}
              >
                {t('settings.confirmDelete')}
              </Button>
              <Button onClick={cancelDelete}>{t('common.cancel')}</Button>
            </Stack>
          ) : (
            <Button color="error" onClick={() => setConfirmDelete(true)}>
              {t('settings.deleteTitle')}
            </Button>
          )}
        </>
      )}
    </Stack>
  );
}
