import { useState, type FormEvent } from 'react';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Paper from '@mui/material/Paper';
import Stack from '@mui/material/Stack';
import TextField from '@mui/material/TextField';
import Typography from '@mui/material/Typography';
import { Link as RouterLink, useNavigate } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import EmptyState from '../components/Common/EmptyState';
import LoadingSpinner from '../components/Common/LoadingSpinner';
import PageTitle from '../components/Common/PageTitle';
import PendingInvitations from '../components/Team/PendingInvitations';
import { useCreateTeam, useTeams } from '../hooks/useTeams';
import { errorMessage, problemSlug } from '../lib/errors';

export default function TeamsPage() {
  const { t } = useTranslation();
  const teams = useTeams();

  return (
    <Stack spacing={3} sx={{ maxWidth: 850, mx: 'auto' }}>
      <PageTitle title={t('teams.title')} />
      <div>
        <Typography variant="h4" component="h1" gutterBottom>
          {t('teams.title')}
        </Typography>
        <Typography color="text.secondary">{t('teams.intro')}</Typography>
      </div>
      <PendingInvitations />
      <CreateTeamForm />
      {teams.isPending && <LoadingSpinner />}
      {teams.isError && (
        <Alert severity="error">{errorMessage(teams.error, t)}</Alert>
      )}
      {teams.data?.length === 0 && <EmptyState title={t('teams.empty')} />}
      <Stack component="ul" spacing={2} sx={{ listStyle: 'none', p: 0, m: 0 }}>
        {teams.data?.map(({ id, name, role }) => (
          <Paper key={id} component="li" variant="outlined" sx={{ p: 2 }}>
            <Stack direction="row" spacing={2} alignItems="center">
              <Box sx={{ flexGrow: 1, minWidth: 0, overflowWrap: 'anywhere' }}>
                <Typography variant="h6" component="h2">
                  {name}
                </Typography>
                <Typography variant="body2" color="text.secondary">
                  {t(`teams.role_${role}`)}
                </Typography>
              </Box>
              <Button
                component={RouterLink}
                to={`/teams/${id}`}
                aria-label={t('teams.openTeam', { name })}
              >
                {t('teams.open')}
              </Button>
            </Stack>
          </Paper>
        ))}
      </Stack>
    </Stack>
  );
}

function CreateTeamForm() {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const create = useCreateTeam();
  const [name, setName] = useState('');

  const handleSubmit = (event: FormEvent) => {
    event.preventDefault();
    create.mutate(name.trim(), {
      onSuccess: (team) => navigate(`/teams/${team.id}`),
    });
  };

  return (
    <Box component="form" onSubmit={handleSubmit}>
      <Stack
        direction={{ xs: 'column', sm: 'row' }}
        spacing={2}
        alignItems={{ sm: 'flex-start' }}
      >
        <TextField
          fullWidth
          required
          label={t('teams.name')}
          value={name}
          helperText={t('teams.nameExample')}
          onChange={(event) => setName(event.target.value)}
          slotProps={{ htmlInput: { maxLength: 60 } }}
        />
        <Button
          type="submit"
          variant="contained"
          disabled={!name.trim()}
          loading={create.isPending}
          sx={{ minHeight: 56, px: 4, flexShrink: 0 }}
        >
          {t('teams.create')}
        </Button>
      </Stack>
      {create.isError && (
        <Alert severity="error" sx={{ mt: 2 }}>
          {problemSlug(create.error) === 'plan-limit-reached'
            ? t('teams.tooManyTeams')
            : errorMessage(create.error, t, 'teams.createFailed')}
        </Alert>
      )}
    </Box>
  );
}
