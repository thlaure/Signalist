import Alert from '@mui/material/Alert';
import Button from '@mui/material/Button';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import { Link as RouterLink } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import PageTitle from '../components/Common/PageTitle';
import PausedNotice from '../components/Digest/PausedNotice';
import SourceManager from '../components/Source/SourceManager';
import { usePrivacy } from '../hooks/usePrivacy';
import { hasDigestConsents } from '../lib/digest';

export default function SourcesPage() {
  const { t } = useTranslation();
  const { profile } = usePrivacy();

  const isPaused = profile.data?.processingRestricted ?? false;

  return (
    <Stack spacing={3} sx={{ maxWidth: 850, mx: 'auto' }}>
      <PageTitle title={t('sources.title')} />
      <div>
        <Typography variant="h4" component="h1" gutterBottom>
          {t('sources.title')}
        </Typography>
        <Typography color="text.secondary">{t('sources.help')}</Typography>
      </div>

      {isPaused && <PausedNotice />}
      {profile.data && !isPaused && !hasDigestConsents(profile.data) && (
        <Alert
          severity="warning"
          role="status"
          action={
            <Button component={RouterLink} to="/digests" color="inherit">
              {t('sources.deliveryLink')}
            </Button>
          }
        >
          {t('sources.deliveryOff')}
        </Alert>
      )}
      <SourceManager />
    </Stack>
  );
}
