import { useTranslation } from 'react-i18next';
import ReadingGoal from '../components/Source/ReadingGoal';
import SourceManager from '../components/Source/SourceManager';
import TeamLoader from '../components/Team/TeamLoader';

export default function TeamSourcesPage() {
  const { t } = useTranslation();

  return (
    <TeamLoader>
      {(team) => (
        <div className="space-y-6">
          <div className="space-y-1">
            <h1>{t('teams.sources')}</h1>
            <p className="text-muted-foreground">
              {t(team.canEdit ? 'teams.sourcesHelp' : 'teams.sourcesReadOnly')}
            </p>
          </div>
          <SourceManager teamId={team.id} canEdit={team.canEdit} />
          <ReadingGoal goal={team.readingGoal} teamId={team.id} canEdit={team.canManage} />
        </div>
      )}
    </TeamLoader>
  );
}
