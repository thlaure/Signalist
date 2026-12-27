import { useTranslation } from 'react-i18next';
import { useDigestTitle } from '../../hooks/useDigestTitle';
import { usePrivacy } from '../../hooks/usePrivacy';
import { formatDateTime, formatDay, formatDayTitle } from '../../lib/dates';
import { hasDigestConsents, isReadable, type Digest } from '../../lib/digest';
import TextLink from '../Common/TextLink';
import AdaptableScreen from '../Screen/AdaptableScreen';
import ArticleList from './ArticleList';

interface DigestReaderProps {
  /** Newest first. */
  digests: Digest[];
  nextRunAt: string;
  /** Everyone in the team sees the same screen. */
  teamId?: string;
  canEdit?: boolean;
}

/** The articles of the last email, then the way to the older ones. */
export default function DigestReader({
  digests,
  nextRunAt,
  teamId,
  canEdit,
}: DigestReaderProps) {
  const { t, i18n } = useTranslation();
  const { profile } = usePrivacy();
  const latest = digests.find(isReadable);

  if (!latest) return null;

  const { items, period, status, kind } = latest;
  const receivesNext =
    profile.data &&
    hasDigestConsents(profile.data) &&
    !profile.data.processingRestricted;

  return (
    <AdaptableScreen
      digests={digests.filter(isReadable)}
      teamId={teamId}
      canEdit={canEdit}
      heading={<h1>{formatDayTitle(period, i18n.language)}</h1>}
      intro={
        <p className="text-muted-foreground text-sm">
          {t('digest.articles', { count: items.length })}{' '}
          {receivesNext &&
            t('digest.nextRun', { date: formatDateTime(nextRunAt, i18n.language) })}{' '}
          {status !== 'sent' && `${t(`digest.status.${status}`)}. `}
          {kind === 'first' && status === 'sent' && t('digest.firstSpam')}
        </p>
      }
    >
      <ArticleList items={items} />
      <OtherDigests digests={digests.filter((digest) => digest !== latest)} />
    </AdaptableScreen>
  );
}

/** Also says what happened to an email with nothing to read. */
export function OtherDigests({ digests }: { digests: Digest[] }) {
  const { t, i18n } = useTranslation();
  const titleOf = useDigestTitle();

  if (digests.length === 0) return null;

  return (
    <section className="space-y-3">
      <h2>{t('digest.others')}</h2>
      <ul className="space-y-3">
        {digests.map((digest) => {
          const { id, team, period, status, items } = digest;
          const day = formatDay(period, i18n.language);
          const name = team ? `${team.name}, ${day}` : day;

          return (
            <li key={id}>
              {items.length > 0 ? (
                <TextLink to={`/digests/${id}`} aria-label={titleOf(digest)}>
                  {name}
                </TextLink>
              ) : (
                name
              )}
              {status !== 'sent' && (
                <span className="text-muted-foreground text-sm">
                  {` · ${t(`digest.status.${status}`)}`}
                </span>
              )}
            </li>
          );
        })}
      </ul>
    </section>
  );
}
