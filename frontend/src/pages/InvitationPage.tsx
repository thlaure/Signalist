import { useNavigate, useSearchParams } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import LoadingSpinner from '../components/Common/LoadingSpinner';
import PageTitle from '../components/Common/PageTitle';
import { useAuth } from '../hooks/useAuth';
import { usePrivacy } from '../hooks/usePrivacy';
import { useOwnInvitations } from '../hooks/useTeams';
import { errorMessage } from '../lib/errors';
import { invitationError, invitationTitle } from '../lib/team';

/** Opened from the invitation email. */
export default function InvitationPage() {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const [params] = useSearchParams();
  const { logout } = useAuth();
  const { profile } = usePrivacy();
  const { list, accept, decline } = useOwnInvitations();
  const id = params.get('id');
  const signature = params.get('signature') ?? undefined;
  const invitation = list.data?.find((item) => item.id === id);
  const email = profile.data?.email;
  const error = accept.error || decline.error;
  // The answered invitation leaves the list just before the next page opens.
  const isAnswered =
    accept.isPending || accept.isSuccess || decline.isPending || decline.isSuccess;

  if (invitation && email) {
    return (
      <div className="space-y-6">
        <PageTitle title={t('teams.invitationPage')} />
        <div className="space-y-1">
          <h1>{invitationTitle(invitation, t)}</h1>
          <p className="text-muted-foreground">{t('teams.intro')}</p>
        </div>
        {error && <Alert variant="destructive">{invitationError(error, t)}</Alert>}
        <div className="flex gap-2">
          <Button
            loading={accept.isPending}
            disabled={isAnswered}
            onClick={() =>
              accept.mutate(
                { id: invitation.id, signature },
                { onSuccess: (team) => navigate(`/teams/${team.id}`) }
              )
            }
          >
            {t('teams.accept')}
          </Button>
          <Button
            variant="outline"
            loading={decline.isPending}
            disabled={isAnswered}
            onClick={() =>
              decline.mutate(invitation.id, { onSuccess: () => navigate('/digests') })
            }
          >
            {t('teams.decline')}
          </Button>
        </div>
        <p className="text-muted-foreground text-sm">
          {t('teams.invitationAccount', { email })}
        </p>
      </div>
    );
  }

  const failed = [list, profile].filter((query) => query.isError);

  if (failed.length > 0) {
    return (
      <Alert variant="destructive">
        {errorMessage(failed[0].error, t)}
        <Button
          variant="outline"
          size="sm"
          onClick={() => failed.forEach((query) => void query.refetch())}
        >
          {t('common.retry')}
        </Button>
      </Alert>
    );
  }

  if (!list.data || !email || isAnswered) return <LoadingSpinner />;

  return (
    <div className="space-y-6">
      <PageTitle title={t('teams.invitationPage')} />
      <div className="space-y-1">
        <h1>{t('teams.invitationMissingTitle')}</h1>
        <p className="text-muted-foreground">
          {t('teams.invitationMissing', { email })}
        </p>
      </div>
      {/* Without a session, the app asks to sign in and comes back here. */}
      <Button variant="outline" onClick={logout}>
        {t('teams.invitationSwitch')}
      </Button>
    </div>
  );
}
