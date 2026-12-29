import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import ConfirmDialog from '../components/Common/ConfirmDialog';
import TeamLoader from '../components/Team/TeamLoader';
import TeamMembers from '../components/Team/TeamMembers';
import { useLeaveTeam } from '../hooks/useTeams';
import { errorMessage } from '../lib/errors';
import type { Team } from '../lib/team';

export default function TeamMembersPage() {
  const { t } = useTranslation();

  return (
    <TeamLoader>
      {(team) => (
        <div className="space-y-6">
          <div className="space-y-1">
            <h1>{t('teams.members')}</h1>
            {team.canManage && team.memberLimit !== null && (
              <p className="text-muted-foreground">
                {t('teams.places', {
                  count: team.placesTaken,
                  limit: team.memberLimit,
                })}
              </p>
            )}
          </div>
          <TeamMembers team={team} />
          <LeaveTeam team={team} />
        </div>
      )}
    </TeamLoader>
  );
}

function LeaveTeam({ team }: { team: Team }) {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const leave = useLeaveTeam(team.id);
  const [isAsking, setIsAsking] = useState(false);

  return (
    <div className="space-y-3">
      {leave.isError && (
        <Alert variant="destructive">{errorMessage(leave.error, t)}</Alert>
      )}
      <Button variant="outline" onClick={() => setIsAsking(true)}>
        {t('teams.leave')}
      </Button>
      <ConfirmDialog
        open={isAsking}
        title={t('teams.leaveTitle', { name: team.name })}
        text={t(team.members.length === 1 ? 'teams.leaveLast' : 'teams.leaveHelp')}
        action={t('teams.leave')}
        isPending={leave.isPending}
        onCancel={() => setIsAsking(false)}
        onConfirm={() =>
          leave.mutate(undefined, {
            onSuccess: () => navigate('/digests'),
            onError: () => setIsAsking(false),
          })
        }
      />
    </div>
  );
}
