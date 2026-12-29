import { useTranslation } from 'react-i18next';
import PageTitle from '../components/Common/PageTitle';
import MailNotice from '../components/Digest/MailNotice';
import ReadingGoal from '../components/Source/ReadingGoal';
import SourceManager from '../components/Source/SourceManager';
import { usePrivacy } from '../hooks/usePrivacy';

export default function SourcesPage() {
  const { t } = useTranslation();
  const { profile } = usePrivacy();

  return (
    <div className="space-y-6">
      <PageTitle title={t('sources.title')} />
      <MailNotice />
      <h1>{t('sources.title')}</h1>
      <SourceManager />
      {profile.data && <ReadingGoal goal={profile.data.readingGoal} />}
    </div>
  );
}
