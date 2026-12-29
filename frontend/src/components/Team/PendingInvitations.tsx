import { useNavigate } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { useOwnInvitations } from '../../hooks/useTeams';
import { invitationError, invitationTitle } from '../../lib/team';

interface PendingInvitationsProps {
  /** The page already says what a team is. */
  isExplained?: boolean;
}

/** Invitations sent to the address of the user, also when they lost the email or signed up after it. */
export default function PendingInvitations({ isExplained = false }: PendingInvitationsProps) {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const { list, accept, decline } = useOwnInvitations();
  const isBusy = accept.isPending || decline.isPending;
  const error = accept.error || decline.error;

  // An extra on other pages: when it cannot load, those pages still work.
  if (!error && !list.data?.length) return null;

  return (
    <div className="space-y-2">
      {error && <Alert variant="destructive">{invitationError(error, t)}</Alert>}
      {list.data?.map((invitation) => (
        <Alert key={invitation.id} role="status">
          <div>
            <p className="font-semibold">{invitationTitle(invitation, t)}</p>
            {!isExplained && <p>{t('teams.intro')}</p>}
          </div>
          <div className="flex gap-2">
            <Button
              size="sm"
              disabled={isBusy}
              onClick={() =>
                accept.mutate(
                  { id: invitation.id },
                  { onSuccess: (joined) => navigate(`/teams/${joined.id}`) }
                )
              }
            >
              {t('teams.accept')}
            </Button>
            <Button
              variant="outline"
              size="sm"
              disabled={isBusy}
              onClick={() => decline.mutate(invitation.id)}
            >
              {t('teams.decline')}
            </Button>
          </div>
        </Alert>
      ))}
    </div>
  );
}
