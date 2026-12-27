import { useTranslation } from 'react-i18next';
import SourceManager from '../components/Source/SourceManager';
import TeamLoader from '../components/Team/TeamLoader';
import { canEditSources } from '../lib/team';

export default function TeamSourcesPage() {
  const { t } = useTranslation();

  return (
    <TeamLoader>
      {(team) => (
        <div className="space-y-6">
          <div className="space-y-1">
            <h1>{t('teams.sources')}</h1>
            <p className="text-muted-foreground">
              {t(canEditSources(team) ? 'teams.sourcesHelp' : 'teams.sourcesReadOnly')}
            </p>
          </div>
          <SourceManager teamId={team.id} canEdit={canEditSources(team)} />
        </div>
      )}
    </TeamLoader>
  );
}
