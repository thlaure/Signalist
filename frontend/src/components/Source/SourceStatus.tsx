import { useTranslation } from 'react-i18next';
import { Badge } from '@/components/ui/badge';
import { Spinner } from '@/components/ui/spinner';
import { sourceState, type Source } from '../../lib/digest';

/** Nothing when the source is read as it should. */
export default function SourceStatus({ source }: { source: Source }) {
  const { t } = useTranslation();

  switch (sourceState(source)) {
    case 'searching':
      return (
        <Badge>
          <Spinner />
          {t('sources.searching')}
        </Badge>
      );
    case 'error':
      return <Badge variant="warning">{t('sources.error')}</Badge>;
    case 'paused':
      return <Badge>{t('sources.paused')}</Badge>;
    case 'duplicate':
      return <Badge variant="warning">{t('sources.duplicate')}</Badge>;
    case 'read':
      return null;
  }
}
