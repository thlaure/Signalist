import { useNavigate, useSearchParams } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import PageTitle from '../components/Common/PageTitle';
import { useOwnInvitations } from '../hooks/useTeams';
import { invitationError } from '../lib/team';

/** Opened from the invitation email. */
export default function InvitationPage() {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const [params] = useSearchParams();
  const { accept } = useOwnInvitations();
  const id = params.get('id');
  const signature = params.get('signature');

  return (
    <div className="space-y-6">
      <PageTitle title={t('teams.invitationTitle')} />
      <div className="space-y-1">
        <h1>{t('teams.invitationTitle')}</h1>
        <p className="text-muted-foreground">{t('teams.invitationHelp')}</p>
      </div>
      {accept.isError && (
        <Alert variant="destructive">{invitationError(accept.error, t)}</Alert>
      )}
      {(!id || !signature) && (
        <Alert variant="destructive">{t('teams.invitationFailed')}</Alert>
      )}
      {id && signature && (
        <Button
          loading={accept.isPending}
          onClick={() =>
            accept.mutate(
              { id, signature },
              { onSuccess: (team) => navigate(`/teams/${team.id}`) }
            )
          }
        >
          {t('teams.accept')}
        </Button>
      )}
    </div>
  );
}
