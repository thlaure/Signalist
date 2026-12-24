import Alert from '@mui/material/Alert';
import Button from '@mui/material/Button';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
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
    <Stack spacing={3} alignItems="flex-start" sx={{ maxWidth: 600, mx: 'auto' }}>
      <PageTitle title={t('teams.invitationTitle')} />
      <Typography variant="h4" component="h1">
        {t('teams.invitationTitle')}
      </Typography>
      <Typography>{t('teams.invitationHelp')}</Typography>
      {accept.isError && (
        <Alert severity="error">{invitationError(accept.error, t)}</Alert>
      )}
      {(!id || !signature) && (
        <Alert severity="error">{t('teams.invitationFailed')}</Alert>
      )}
      {id && signature && (
        <Button
          variant="contained"
          size="large"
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
    </Stack>
  );
}
