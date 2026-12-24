import { useState, type FormEvent, type ReactNode } from 'react';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import MenuItem from '@mui/material/MenuItem';
import Stack from '@mui/material/Stack';
import TextField from '@mui/material/TextField';
import Typography from '@mui/material/Typography';
import { useTranslation } from 'react-i18next';
import { isProblemError } from '../../api/client';
import { useTeam } from '../../hooks/useTeams';
import { errorMessage } from '../../lib/errors';
import {
  isFull,
  memberName,
  type Team,
  type TeamMember,
  type TeamRole,
} from '../../lib/team';
import ConfirmDialog from '../Common/ConfirmDialog';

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
    <Stack spacing={2}>
      {error && (
        <Alert severity="error">
          {isLastAdmin
            ? t('teams.lastAdmin')
            : errorMessage(error, t, 'teams.actionFailed')}
        </Alert>
      )}
      <Stack component="ul" spacing={2} sx={{ listStyle: 'none', p: 0, m: 0 }}>
        {team.members.map((member) => {
          const name = memberName(member);

          return (
            <Row key={member.id} title={name} note={member.isYou ? t('teams.you') : member.name && member.email}>
              {isAdmin ? (
                <TextField
                  select
                  size="small"
                  value={member.role}
                  disabled={isBusy}
                  onChange={(event) => {
                    forgetErrors();
                    changeRole.mutate({
                      memberId: member.id,
                      role: event.target.value as TeamRole,
                    });
                  }}
                  slotProps={{
                    select: { SelectDisplayProps: { 'aria-label': t('teams.roleOf', { name }) } },
                  }}
                >
                  {ROLES.map((role) => (
                    <MenuItem key={role} value={role}>
                      {t(`teams.role_${role}`)}
                    </MenuItem>
                  ))}
                </TextField>
              ) : (
                <Typography variant="body2">{t(`teams.role_${member.role}`)}</Typography>
              )}
              {isAdmin && !member.isYou && (
                <Button
                  color="error"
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
      </Stack>
      {isAdmin && <InviteForm team={team} />}

      <ConfirmDialog
        open={removing !== null}
        title={t('teams.removeTitle', { name: removing ? memberName(removing) : '' })}
        text={t('teams.removeHelp')}
        action={t('teams.remove')}
        isPending={removeMember.isPending}
        onCancel={() => setRemoving(null)}
        onConfirm={() =>
          removing &&
          removeMember.mutate(removing.id, { onSettled: () => setRemoving(null) })
        }
      />
    </Stack>
  );
}

interface RowProps {
  title: string;
  note: string | null;
  children: ReactNode;
}

function Row({ title, note, children }: RowProps) {
  return (
    <Stack component="li" direction="row" flexWrap="wrap" alignItems="center" gap={1}>
      <Box sx={{ flexGrow: 1, minWidth: 180, overflowWrap: 'anywhere' }}>
        <Typography>{title}</Typography>
        {note && (
          <Typography variant="body2" color="text.secondary">
            {note}
          </Typography>
        )}
      </Box>
      {children}
    </Stack>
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
    return <Alert severity="info">{t('teams.full', { limit })}</Alert>;
  }

  return (
    <Box component="form" onSubmit={handleSubmit}>
      <Stack direction={{ xs: 'column', sm: 'row' }} spacing={2}>
        <TextField
          fullWidth
          required
          type="email"
          label={t('teams.email')}
          value={email}
          onChange={(event) => setEmail(event.target.value)}
          slotProps={{ htmlInput: { maxLength: 180 } }}
        />
        <Button
          type="submit"
          variant="contained"
          disabled={!email.trim()}
          loading={invite.isPending}
          sx={{ minHeight: 56, px: 4 }}
        >
          {t('teams.invite')}
        </Button>
      </Stack>
      <Box role="status" mt={1}>
        {invite.isSuccess && <Alert severity="success">{t('teams.invited')}</Alert>}
      </Box>
      {invite.isError && (
        <Alert severity="error">
          {errorMessage(invite.error, t, 'teams.inviteFailed')}
        </Alert>
      )}
    </Box>
  );
}
