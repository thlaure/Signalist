import Chip from '@mui/material/Chip';
import CircularProgress from '@mui/material/CircularProgress';
import { useTranslation } from 'react-i18next';
import { formatDateTime } from '../../lib/dates';
import { sourceState, type Source } from '../../lib/digest';

export default function SourceStatus({ source }: { source: Source }) {
  const { t, i18n } = useTranslation();

  switch (sourceState(source)) {
    case 'searching':
      return (
        <Chip
          size="small"
          color="primary"
          variant="outlined"
          icon={<CircularProgress size={14} aria-hidden />}
          label={t('sources.searching')}
        />
      );
    case 'error':
      return <Chip size="small" color="warning" label={t('sources.error')} />;
    case 'paused':
      return <Chip size="small" label={t('sources.paused')} />;
    case 'duplicate':
      return (
        <Chip size="small" color="warning" label={t('sources.duplicate')} />
      );
    case 'read':
      return (
        <Chip
          size="small"
          color="success"
          variant="outlined"
          label={t('sources.read', {
            date: formatDateTime(source.lastFetchedAt ?? '', i18n.language),
          })}
        />
      );
  }
}
