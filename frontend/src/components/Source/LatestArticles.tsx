import { useTranslation } from 'react-i18next';
import type { Source } from '../../lib/digest';

/** Shows that the right part of the site is followed. */
export default function LatestArticles({ source: { state, latest } }: { source: Source }) {
  const { t } = useTranslation();

  if (state !== 'read') return null;
  if (latest.length === 0) {
    return <p className="text-muted-foreground text-sm">{t('sources.noArticle')}</p>;
  }

  return (
    <details className="text-sm">
      <summary className="text-muted-foreground w-fit cursor-pointer">
        {t('sources.latest')}
      </summary>
      <ul className="mt-2 list-disc space-y-1 pl-5">
        {latest.map(({ title, url }) => (
          <li key={url}>
            <a
              href={url}
              target="_blank"
              rel="noopener noreferrer"
              className="underline underline-offset-4"
            >
              {title}
              <span className="sr-only">{` (${t('digest.newTab')})`}</span>
            </a>
          </li>
        ))}
      </ul>
    </details>
  );
}
