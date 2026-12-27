import { useState, type FormEvent } from 'react';
import { useNavigate } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import FormField from '../components/Common/FormField';
import LoadingSpinner from '../components/Common/LoadingSpinner';
import PageTitle from '../components/Common/PageTitle';
import PendingInvitations from '../components/Team/PendingInvitations';
import { usePrivacy } from '../hooks/usePrivacy';
import { useCreateTeam } from '../hooks/useTeams';
import { errorMessage, problemSlug } from '../lib/errors';

/** Create a team, or join one. The teams one has are always at the top of the app. */
export default function TeamsPage() {
  const { t } = useTranslation();
  const { profile } = usePrivacy();

  return (
    <div className="space-y-6">
      <PageTitle title={t('teams.title')} />
      <div className="space-y-1">
        <h1>{t('teams.title')}</h1>
        <p className="text-muted-foreground">{t('teams.intro')}</p>
      </div>
      <PendingInvitations />
      {profile.isPending ? (
        <LoadingSpinner />
      ) : (
        <CreateTeamForm needsName={profile.data?.displayName === ''} />
      )}
    </div>
  );
}

function CreateTeamForm({ needsName }: { needsName: boolean }) {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const create = useCreateTeam();
  const { change } = usePrivacy();
  const [name, setName] = useState('');
  const [ownName, setOwnName] = useState('');

  const createTeam = () =>
    create.mutate(name.trim(), {
      onSuccess: (team) => navigate(`/teams/${team.id}`),
    });
  const handleSubmit = (event: FormEvent) => {
    event.preventDefault();
    if (needsName) {
      change.mutate(
        { type: 'profile', displayName: ownName.trim() },
        { onSuccess: createTeam }
      );
    } else createTeam();
  };

  return (
    <form onSubmit={handleSubmit} className="max-w-md space-y-4">
      <FormField
        required
        label={t('teams.name')}
        placeholder={t('teams.nameExample')}
        value={name}
        onChange={(event) => setName(event.target.value)}
        maxLength={60}
      />
      {needsName && (
        <FormField
          required
          label={t('settings.displayName')}
          help={t('teams.ownNameHelp')}
          value={ownName}
          onChange={(event) => setOwnName(event.target.value)}
          maxLength={100}
          autoComplete="name"
        />
      )}
      <Button
        type="submit"
        disabled={!name.trim() || (needsName && !ownName.trim())}
        loading={change.isPending || create.isPending}
      >
        {t('teams.create')}
      </Button>
      {change.isError && (
        <Alert variant="destructive">{errorMessage(change.error, t)}</Alert>
      )}
      {create.isError && (
        <Alert variant="destructive">
          {problemSlug(create.error) === 'plan-limit-reached'
            ? t('teams.tooManyTeams')
            : errorMessage(create.error, t, 'teams.createFailed')}
        </Alert>
      )}
    </form>
  );
}
