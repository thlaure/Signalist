import Alert from '@mui/material/Alert';
import Button from '@mui/material/Button';
import Stack from '@mui/material/Stack';
import { useNavigate } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { useOwnInvitations } from '../../hooks/useTeams';
import { invitationError } from '../../lib/team';

/** Invitations sent to the address of the user, also when they lost the email or signed up after it. */
export default function PendingInvitations() {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const { list, accept, decline } = useOwnInvitations();
  const isBusy = accept.isPending || decline.isPending;
  const error = accept.error || decline.error;

  // An extra on other pages: when it cannot load, those pages still work.
  if (!error && !list.data?.length) return null;

  return (
    <Stack spacing={1} mb={3}>
      {error && <Alert severity="error">{invitationError(error, t)}</Alert>}
      {list.data?.map(({ id, team }) => (
        <Alert key={id} severity="info" role="status">
          {t('teams.invitationText', { team })}
          <Stack direction="row" spacing={1} mt={1}>
            <Button
              variant="contained"
              size="small"
              disabled={isBusy}
              onClick={() =>
                accept.mutate(
                  { id },
                  { onSuccess: (joined) => navigate(`/teams/${joined.id}`) }
                )
              }
            >
              {t('teams.accept')}
            </Button>
            <Button
              color="inherit"
              size="small"
              disabled={isBusy}
              onClick={() => decline.mutate(id)}
            >
              {t('teams.decline')}
            </Button>
          </Stack>
        </Alert>
      ))}
    </Stack>
  );
}
