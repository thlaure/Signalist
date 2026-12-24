import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Chip from '@mui/material/Chip';
import Link from '@mui/material/Link';
import Paper from '@mui/material/Paper';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import { visuallyHidden } from '@mui/utils';
import { Link as RouterLink } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { useDigestTitle } from '../../hooks/useDigestTitle';
import type { Digest } from '../../lib/digest';
import AdaptableScreen from '../Screen/AdaptableScreen';

function DigestCard({ digest }: { digest: Digest }) {
  const { t } = useTranslation();
  const title = useDigestTitle()(digest);
  const count = digest.items.length;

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
      {digest.items.map(({ url, title: articleTitle, source }, index) => (
        <Box key={index} mt={1} sx={{ overflowWrap: 'anywhere' }}>
          <Link href={url} target="_blank" rel="noopener noreferrer">
            {articleTitle}
            <Box component="span" sx={visuallyHidden}>
              {` (${t('digest.newTab')})`}
            </Box>
          </Link>
          <Typography variant="body2" color="text.secondary">
            {source}
          </Typography>
        </Box>
      ))}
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

interface DigestHistoryProps {
  digests: Digest[];
  /** Everyone in the team sees the same screen. */
  teamId?: string;
  canEdit?: boolean;
}

export default function DigestHistory({ digests, teamId, canEdit }: DigestHistoryProps) {
  const { t } = useTranslation();

  return (
    <section>
      <Typography variant="h5" component="h2" gutterBottom>
        {t(teamId ? 'digest.teamHistory' : 'digest.history')}
      </Typography>
      <Typography variant="body2" color="text.secondary" mb={2}>
        {t('digest.aiNotice')}
      </Typography>
      <AdaptableScreen digests={digests} teamId={teamId} canEdit={canEdit}>
        <Stack component="ul" spacing={2} sx={{ listStyle: 'none', p: 0, m: 0 }}>
          {digests.map((digest) => (
            <DigestCard key={digest.id} digest={digest} />
          ))}
        </Stack>
      </AdaptableScreen>
    </section>
  );
}
