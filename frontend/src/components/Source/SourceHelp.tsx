import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import {
  sourceState,
  type Source,
  type SourceErrorCode,
} from '../../lib/digest';

const HELP_BY_CODE: Record<SourceErrorCode, string> = {
  no_feed: 'sources.noFeedHelp',
  unreachable: 'sources.unreachableHelp',
  duplicate: 'sources.duplicateHelp',
};

/** What to do about a source that is not followed. Nothing when all is well. */
export default function SourceHelp({ source }: { source: Source }) {
  const { t } = useTranslation();
  const state = sourceState(source);

  if (state !== 'error' && state !== 'duplicate') return null;

  return (
    <Alert variant="warning" role="note">
      {t(source.errorCode ? HELP_BY_CODE[source.errorCode] : 'sources.errorHelp')}
    </Alert>
  );
}
