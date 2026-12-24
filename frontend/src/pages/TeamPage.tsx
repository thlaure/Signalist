import { useState, type ReactNode } from 'react';
import Alert from '@mui/material/Alert';
import Button from '@mui/material/Button';
import Paper from '@mui/material/Paper';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import ArrowBackIcon from '@mui/icons-material/ArrowBack';
import { Link as RouterLink, useNavigate, useParams } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { isProblemError } from '../api/client';
import ConfirmDialog from '../components/Common/ConfirmDialog';
import LoadingSpinner from '../components/Common/LoadingSpinner';
import PageTitle from '../components/Common/PageTitle';
import DigestHistory from '../components/Digest/DigestHistory';
import SourceManager from '../components/Source/SourceManager';
import TeamMail from '../components/Team/TeamMail';
import TeamMembers from '../components/Team/TeamMembers';
import { useDigests } from '../hooks/useDigestMvp';
import { useLeaveTeam, useTeam } from '../hooks/useTeams';
import { errorMessage } from '../lib/errors';
import { canEditSources, type Team } from '../lib/team';

export default function TeamPage() {
  const { t } = useTranslation();
  const { id = '' } = useParams();
  const { team } = useTeam(id);
  const isMissing = isProblemError(team.error) && team.error.problem.status === 404;

  return (
    <Stack spacing={3} sx={{ maxWidth: 850, mx: 'auto' }}>
      <PageTitle title={team.data?.name ?? t('teams.title')} />
      <Button
        component={RouterLink}
        to="/teams"
        startIcon={<ArrowBackIcon />}
        sx={{ alignSelf: 'flex-start' }}
      >
        {t('teams.backToList')}
      </Button>
      {team.isPending && <LoadingSpinner />}
      {team.isError && (
        <Alert severity="error">
          {isMissing ? t('teams.notFound') : errorMessage(team.error, t)}
        </Alert>
      )}
      {team.data && <TeamContent team={team.data} />}
    </Stack>
  );
}

function TeamContent({ team }: { team: Team }) {
  const { t } = useTranslation();
  const canEdit = canEditSources(team);
  const digests =
    useDigests().data?.items.filter((digest) => digest.team?.id === team.id) ?? [];
  const places = team.members.length + team.invitations.length;

  return (
    <>
      <Typography variant="h4" component="h1" sx={{ overflowWrap: 'anywhere' }}>
        {team.name}
      </Typography>
      <Section
        title={t('teams.sources')}
        help={t(canEdit ? 'teams.sourcesHelp' : 'teams.sourcesReadOnly')}
      >
        <SourceManager teamId={team.id} canEdit={canEdit} />
      </Section>
      <Section
        title={t('teams.members')}
        help={
          team.role === 'admin' && team.memberLimit >= 0
            ? t('teams.places', { count: places, limit: team.memberLimit })
            : undefined
        }
      >
        <TeamMembers team={team} />
      </Section>
      <Section title={t('teams.mail')} help={t('teams.mailHelp')}>
        <TeamMail team={team} />
      </Section>
      {digests.length > 0 && (
        <DigestHistory digests={digests} teamId={team.id} canEdit={canEdit} />
      )}
      <LeaveTeam team={team} />
    </>
  );
}

interface SectionProps {
  title: string;
  help?: string;
  children: ReactNode;
}

function Section({ title, help, children }: SectionProps) {
  return (
    <Paper component="section" variant="outlined" sx={{ p: { xs: 2, sm: 3 } }}>
      <Typography variant="h6" component="h2">
        {title}
      </Typography>
      {help && <Typography color="text.secondary">{help}</Typography>}
      <Stack mt={2}>{children}</Stack>
    </Paper>
  );
}

function LeaveTeam({ team }: { team: Team }) {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const leave = useLeaveTeam(team.id);
  const [isAsking, setIsAsking] = useState(false);
  const isLastAdmin =
    isProblemError(leave.error) && leave.error.problem.status === 409;

  return (
    <div>
      {leave.isError && (
        <Alert severity="error" sx={{ mb: 2 }}>
          {isLastAdmin ? t('teams.lastAdmin') : errorMessage(leave.error, t)}
        </Alert>
      )}
      <Button color="error" onClick={() => setIsAsking(true)}>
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
            onSuccess: () => navigate('/teams'),
            onError: () => setIsAsking(false),
          })
        }
      />
    </div>
  );
}
