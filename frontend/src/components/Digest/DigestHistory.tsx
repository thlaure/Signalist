import Button from '@mui/material/Button';
import Chip from '@mui/material/Chip';
import Paper from '@mui/material/Paper';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import { Link as RouterLink } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { useDigestTitle } from '../../hooks/useDigestTitle';
import type { Digest } from '../../lib/digest';

const PREVIEW_SIZE = 3;

function DigestCard({ digest }: { digest: Digest }) {
  const { t } = useTranslation();
  const title = useDigestTitle()(digest);
  const count = digest.items.length;
  const preview = digest.items
    .slice(0, PREVIEW_SIZE)
    .map((item) => item.title)
    .join(' · ');

  return (
    <Paper component="li" variant="outlined" sx={{ p: 2 }}>
      <Stack direction="row" flexWrap="wrap" alignItems="center" gap={1}>
        <Typography variant="h6" component="h3">
          {title}
        </Typography>
        {digest.kind === 'first' && !digest.team && (
          <Chip size="small" color="primary" label={t('digest.firstBadge')} />
        )}
      </Stack>
      <Typography variant="body2" color="text.secondary">
        {t(`mvp.status.${digest.status}`)}
        {count > 0 && ` · ${t('digest.articles', { count })}`}
      </Typography>
      {preview && (
        <Typography mt={1} sx={{ overflowWrap: 'anywhere' }}>
          {preview}
        </Typography>
      )}
      {count > 0 && (
        <Button
          component={RouterLink}
          to={`/digests/${digest.id}`}
          aria-label={t('digest.readTitle', { title })}
          sx={{ mt: 1, ml: -1 }}
        >
          {t('digest.read')}
        </Button>
      )}
    </Paper>
  );
}

export default function DigestHistory({ digests }: { digests: Digest[] }) {
  const { t } = useTranslation();

  return (
    <section>
      <Typography variant="h5" component="h2" gutterBottom>
        {t('digest.history')}
      </Typography>
      <Typography variant="body2" color="text.secondary" mb={2}>
        {t('digest.aiNotice')}
      </Typography>
      <Stack component="ul" spacing={2} sx={{ listStyle: 'none', p: 0, m: 0 }}>
        {digests.map((digest) => (
          <DigestCard key={digest.id} digest={digest} />
        ))}
      </Stack>
    </section>
  );
}
