import Alert, { type AlertColor } from '@mui/material/Alert';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import LinearProgress from '@mui/material/LinearProgress';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import { Link as RouterLink } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { isInProgress, type Digest } from '../../lib/digest';

const SEVERITIES: Record<string, AlertColor> = {
  sent: 'success',
  failed: 'error',
  cancelled: 'warning',
  selection_required: 'warning',
  uncertain: 'warning',
};

/** Follows the first digest from the request to its outcome, always with a next step. */
export default function FirstDigestStatus({ digest }: { digest: Digest }) {
  const { t } = useTranslation();
  const { status } = digest;

  if (isInProgress(digest)) {
    return (
      <Box role="status">
        <LinearProgress aria-label={t(`firstDigest.${status}`)} sx={{ mb: 2 }} />
        <Typography>{t(`firstDigest.${status}`)}</Typography>
        <Typography variant="body2" color="text.secondary">
          {t('firstDigest.canLeave')}
        </Typography>
      </Box>
    );
  }

  return (
    <Alert severity={SEVERITIES[status] ?? 'info'} role="status">
      <Typography variant="body2">{t(`firstDigest.${status}`)}</Typography>
      <Stack direction="row" flexWrap="wrap" gap={1} mt={1}>
        {digest.items.length > 0 && (
          <Button
            component={RouterLink}
            to={`/digests/${digest.id}`}
            variant="contained"
            size="small"
          >
            {t('firstDigest.read')}
          </Button>
        )}
        {status === 'empty' && (
          <Button component={RouterLink} to="/sources" size="small" color="inherit">
            {t('firstDigest.addSource')}
          </Button>
        )}
        {status === 'selection_required' && (
          <Button component={RouterLink} to="/sources" size="small" color="inherit">
            {t('firstDigest.chooseSources')}
          </Button>
        )}
      </Stack>
    </Alert>
  );
}
