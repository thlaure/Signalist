import Alert from '@mui/material/Alert';
import Button from '@mui/material/Button';
import Typography from '@mui/material/Typography';
import { useTranslation } from 'react-i18next';
import { useRequestFirstDigest } from '../../hooks/useDigestMvp';
import { errorMessage } from '../../lib/errors';

interface RequestFirstDigestProps {
  label: string;
  /** Why the button is off, null when it can be used. */
  blocker?: string | null;
}

export default function RequestFirstDigest({
  label,
  blocker = null,
}: RequestFirstDigestProps) {
  const { t } = useTranslation();
  const request = useRequestFirstDigest();

  return (
    <div>
      {request.isError && (
        <Alert severity="error" sx={{ mb: 2 }}>
          {errorMessage(request.error, t, 'onboarding.requestFailed')}
        </Alert>
      )}
      <Button
        variant="contained"
        size="large"
        disabled={blocker !== null}
        loading={request.isPending}
        onClick={() => request.mutate()}
        aria-describedby={blocker ? 'first-digest-blocker' : undefined}
        sx={{ width: { xs: '100%', sm: 'auto' } }}
      >
        {label}
      </Button>
      <Typography
        id="first-digest-blocker"
        role="status"
        variant="body2"
        color="text.secondary"
        mt={1}
      >
        {blocker}
      </Typography>
    </div>
  );
}
