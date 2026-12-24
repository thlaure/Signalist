import Alert from '@mui/material/Alert';
import Button from '@mui/material/Button';
import Link from '@mui/material/Link';
import Paper from '@mui/material/Paper';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import ArrowBackIcon from '@mui/icons-material/ArrowBack';
import OpenInNewIcon from '@mui/icons-material/OpenInNew';
import { Link as RouterLink, useParams } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { isProblemError } from '../api/client';
import PageTitle from '../components/Common/PageTitle';
import LoadingSpinner from '../components/Common/LoadingSpinner';
import { useDigest } from '../hooks/useDigestMvp';
import { useDigestTitle } from '../hooks/useDigestTitle';
import type { Digest, DigestItem } from '../lib/digest';
import { errorMessage } from '../lib/errors';

export default function DigestPage() {
  const { t } = useTranslation();
  const { id } = useParams();
  const digest = useDigest(id);
  const isMissing =
    isProblemError(digest.error) && digest.error.problem.status === 404;

  return (
    <Stack spacing={3} sx={{ maxWidth: 850, mx: 'auto' }}>
      {!digest.data && <PageTitle title={t('digest.title')} />}
      <Button
        component={RouterLink}
        to="/digests"
        startIcon={<ArrowBackIcon />}
        sx={{ alignSelf: 'flex-start' }}
      >
        {t('digest.backToList')}
      </Button>
      {digest.isPending && <LoadingSpinner />}
      {digest.isError && (
        <Alert severity="error">
          {isMissing ? t('digest.notFound') : errorMessage(digest.error, t)}
        </Alert>
      )}
      {digest.data && <DigestContent digest={digest.data} />}
    </Stack>
  );
}

function DigestContent({ digest }: { digest: Digest }) {
  const { t } = useTranslation();
  const title = useDigestTitle()(digest);

  return (
    <>
      <PageTitle title={title} />
      <div>
        <Typography variant="h4" component="h1" gutterBottom>
          {title}
        </Typography>
        <Typography color="text.secondary">
          {t(`mvp.status.${digest.status}`)}
        </Typography>
      </div>
      {digest.items.length > 0 && (
        <Alert severity="info" role="note">
          {t('digest.aiNotice')}
        </Alert>
      )}
      {digest.items.map((item) => (
        <DigestArticle key={item.url} item={item} />
      ))}
    </>
  );
}

function DigestArticle({ item }: { item: DigestItem }) {
  const { t } = useTranslation();

  return (
    <Paper component="article" variant="outlined" sx={{ p: { xs: 2, sm: 3 } }}>
      <Typography variant="h6" component="h2" sx={{ overflowWrap: 'anywhere' }}>
        <Link href={item.url} target="_blank" rel="noopener noreferrer">
          {item.title}{' '}
          <OpenInNewIcon
            fontSize="inherit"
            titleAccess={t('digest.newTab')}
            sx={{ verticalAlign: 'middle' }}
          />
        </Link>
      </Typography>
      <Typography variant="body2" color="text.secondary" mb={2}>
        {item.source}
      </Typography>
      <Typography color={item.summary ? 'text.primary' : 'text.secondary'}>
        {item.summary || t('digest.noSummary')}
      </Typography>
    </Paper>
  );
}
