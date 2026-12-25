import { useTranslation } from 'react-i18next';
import { formatDay } from '../lib/dates';
import type { Digest } from '../lib/digest';

export function useDigestTitle(): (digest: Digest) => string {
  const { t, i18n } = useTranslation();

  return ({ kind, period, team }) => {
    const date = formatDay(period, i18n.language);
    if (team) return t('digest.teamTitle', { team: team.name, date });

    return t(kind === 'first' ? 'digest.firstTitle' : 'digest.weeklyTitle', { date });
  };
}
