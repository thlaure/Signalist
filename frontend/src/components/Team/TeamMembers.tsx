import { useState, type FormEvent, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { isProblemError } from '../../api/client';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { NativeSelect } from '@/components/ui/native-select';
import { useTeam } from '../../hooks/useTeams';
import { errorMessage, problemSlug } from '../../lib/errors';
import {
  isFull,
  memberName,
  type Team,
  type TeamMember,
  type TeamRole,
} from '../../lib/team';
import ConfirmDialog from '../Common/ConfirmDialog';
import FormField from '../Common/FormField';

const ROLES: TeamRole[] = ['admin', 'curator', 'reader'];

export default function TeamMembers({ team }: { team: Team }) {
  const { t } = useTranslation();
  const { cancelInvitation, changeRole, removeMember } = useTeam(team.id);
  const [removing, setRemoving] = useState<TeamMember | null>(null);

  const isAdmin = team.role === 'admin';
  const isBusy =
    cancelInvitation.isPending || changeRole.isPending || removeMember.isPending;
  const error = cancelInvitation.error || changeRole.error || removeMember.error;
  const isLastAdmin = isProblemError(error) && error.problem.status === 409;
  // An old error must not stay next to a new action that works.
  const forgetErrors = () =>
    [cancelInvitation, changeRole, removeMember].forEach((action) => action.reset());

  return (
    <div className="space-y-6">
      {error && (
        <Alert variant="destructive">
          {isLastAdmin
            ? t('teams.lastAdmin')
            : errorMessage(error, t, 'teams.actionFailed')}
        </Alert>
      )}
      {isAdmin && <InviteForm team={team} />}
      <ul className="divide-y border-y">
        {team.members.map((member) => {
          const name = memberName(member) || t('teams.noName');

          return (
            <Row key={member.id} title={name} note={member.isYou ? t('teams.you') : member.name && member.email}>
              {isAdmin ? (
                <NativeSelect
                  aria-label={t('teams.roleOf', { name })}
                  value={member.role}
                  disabled={isBusy}
                  onChange={(event) => {
                    forgetErrors();
                    changeRole.mutate({
                      memberId: member.id,
                      role: event.target.value as TeamRole,
                    });
                  }}
                >
                  {ROLES.map((role) => (
                    <option key={role} value={role}>
                      {t(`teams.role_${role}`)}
                    </option>
                  ))}
                </NativeSelect>
              ) : (
                <span className="text-sm">{t(`teams.role_${member.role}`)}</span>
              )}
              {isAdmin && !member.isYou && (
                <Button
                  variant="ghost"
                  size="sm"
                  disabled={isBusy}
                  onClick={() => {
                    forgetErrors();
                    setRemoving(member);
                  }}
                  aria-label={t('teams.removeMember', { name })}
                >
                  {t('teams.remove')}
                </Button>
              )}
            </Row>
          );
        })}
        {team.invitations.map(({ id, email }) => (
          <Row key={id} title={email} note={t('teams.waiting')}>
            <Button
              variant="ghost"
              size="sm"
              disabled={isBusy}
              onClick={() => {
                forgetErrors();
                cancelInvitation.mutate(id);
              }}
              aria-label={t('teams.cancelInvitation', { email })}
            >
              {t('common.cancel')}
            </Button>
          </Row>
        ))}
      </ul>

      <ConfirmDialog
        open={removing !== null}
        title={t('teams.removeTitle', {
          name: removing && (memberName(removing) || t('teams.noName')),
        })}
        text={t('teams.removeHelp')}
        action={t('teams.remove')}
        isPending={removeMember.isPending}
        onCancel={() => setRemoving(null)}
        onConfirm={() =>
          removing &&
          removeMember.mutate(removing.id, { onSettled: () => setRemoving(null) })
        }
      />
    </div>
  );
}

interface RowProps {
  title: string;
  note: string | null;
  children: ReactNode;
}

function Row({ title, note, children }: RowProps) {
  return (
    <li className="flex flex-wrap items-center gap-2 py-3">
      <div className="min-w-0 basis-44 grow">
        <p>{title}</p>
        {note && <p className="text-muted-foreground text-sm">{note}</p>}
      </div>
      {children}
    </li>
  );
}

function InviteForm({ team }: { team: Team }) {
  const { t } = useTranslation();
  const { invite } = useTeam(team.id);
  const [email, setEmail] = useState('');
  const limit = team.memberLimit;

  const handleSubmit = (event: FormEvent) => {
    event.preventDefault();
    invite.mutate(email.trim(), { onSuccess: () => setEmail('') });
  };

  if (isFull(team)) {
    return <Alert role="note">{t('teams.full', { limit })}</Alert>;
  }

  return (
    <form onSubmit={handleSubmit} className="space-y-3">
      <FormField
        required
        type="email"
        label={t('teams.email')}
        value={email}
        onChange={(event) => setEmail(event.target.value)}
        maxLength={180}
        action={
          <Button type="submit" disabled={!email.trim()} loading={invite.isPending}>
            {t('teams.invite')}
          </Button>
        }
      />
      <div role="status">
        {invite.isSuccess && (
          <Alert variant="success" role="note">
            {t('teams.invited')}
          </Alert>
        )}
      </div>
      {invite.isError && (
        <Alert variant="destructive">
          {problemSlug(invite.error) === 'plan-limit-reached'
            ? t('teams.full', { limit })
            : errorMessage(invite.error, t, 'teams.inviteFailed')}
        </Alert>
      )}
    </form>
  );
}
