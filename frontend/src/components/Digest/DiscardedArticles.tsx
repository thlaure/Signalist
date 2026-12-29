import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { useDiscardedArticles } from '../../hooks/useDigestMvp';
import type { Digest } from '../../lib/digest';
import { errorMessage } from '../../lib/errors';
import LoadingSpinner from '../Common/LoadingSpinner';
import TextLink from '../Common/TextLink';

/** What the AI left out, so that nobody has to trust it blindly. */
export default function DiscardedArticles({ digest }: { digest: Digest }) {
  const { t } = useTranslation();
  const [isOpen, setIsOpen] = useState(false);
  const { data, isPending, error } = useDiscardedArticles(digest.id, isOpen);
  const { discardedCount: count, team } = digest;

  if (count === 0) return null;

  return (
    <details onToggle={(event) => setIsOpen(event.currentTarget.open)}>
      <summary className="cursor-pointer font-medium">{t('digest.discarded', { count })}</summary>
      <div className="mt-3 space-y-4">
        <p className="text-muted-foreground text-sm">
          {t('digest.discardedHelp')}{' '}
          <TextLink to={team ? `/teams/${team.id}/sources` : '/sources'}>
            {t('digest.changeGoal')}
          </TextLink>
        </p>
        {isOpen && isPending && <LoadingSpinner />}
        {error && <Alert variant="destructive">{errorMessage(error, t)}</Alert>}
        <ul className="space-y-3">
          {data?.map(({ title, url, source }) => (
            <li key={url}>
              <a
                href={url}
                target="_blank"
                rel="noopener noreferrer"
                className="underline-offset-4 hover:underline"
              >
                {title}
                <span className="sr-only">{` (${t('digest.newTab')})`}</span>
              </a>
              <p className="text-muted-foreground text-sm">{source}</p>
            </li>
          ))}
        </ul>
      </div>
    </details>
  );
}
