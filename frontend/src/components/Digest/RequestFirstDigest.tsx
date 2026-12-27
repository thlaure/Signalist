import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { useRequestFirstDigest } from '../../hooks/useDigestMvp';
import { errorMessage } from '../../lib/errors';

interface RequestFirstDigestProps {
  label: string;
  /** Why the button is off, null when it can be used. */
  blocker: string | null;
}

export default function RequestFirstDigest({
  label,
  blocker,
}: RequestFirstDigestProps) {
  const { t } = useTranslation();
  const request = useRequestFirstDigest();

  return (
    <div className="space-y-3">
      {request.isError && (
        <Alert variant="destructive">
          {errorMessage(request.error, t, 'onboarding.requestFailed')}
        </Alert>
      )}
      <Button
        disabled={blocker !== null}
        loading={request.isPending}
        onClick={() => request.mutate()}
        aria-describedby={blocker ? 'first-digest-blocker' : undefined}
        className="w-full sm:w-auto"
      >
        {label}
      </Button>
      <p
        id="first-digest-blocker"
        role="status"
        className="text-muted-foreground text-sm"
      >
        {blocker}
      </p>
    </div>
  );
}
