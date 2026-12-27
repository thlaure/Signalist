import { useTranslation } from 'react-i18next';
import PageTitle from '../components/Common/PageTitle';
import MailNotice from '../components/Digest/MailNotice';
import SourceManager from '../components/Source/SourceManager';

export default function SourcesPage() {
  const { t } = useTranslation();

  return (
    <div className="space-y-6">
      <PageTitle title={t('sources.title')} />
      <MailNotice />
      <div className="space-y-1">
        <h1>{t('sources.title')}</h1>
        <p className="text-muted-foreground">{t('sources.help')}</p>
      </div>
      <SourceManager />
    </div>
  );
}
