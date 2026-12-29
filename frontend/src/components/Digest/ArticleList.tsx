import { useTranslation } from 'react-i18next';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { useMarkRead, useRateArticle } from '../../hooks/useDigestMvp';
import type { Digest, DigestItem } from '../../lib/digest';

export default function ArticleList({ digest }: { digest: Digest }) {
  const { t } = useTranslation();
  const { mutate } = useMarkRead(digest.id);
  const { mutate: rate } = useRateArticle(digest.id);
  const unread = digest.items.filter(({ isRead }) => !isRead).length;

  return (
    <div className="space-y-3">
      {unread > 1 && (
        <Button variant="outline" size="sm" onClick={() => mutate({ url: null, isRead: true })}>
          {t('digest.markAllRead')}
        </Button>
      )}
      <div className="divide-y border-y">
        {digest.items.map((item) => (
          <Article
            key={item.url}
            item={item}
            onMark={(isRead) => mutate({ url: item.url, isRead })}
            onRate={(isUseful) => rate({ url: item.url, isUseful })}
          />
        ))}
      </div>
    </div>
  );
}

interface ArticleProps {
  item: DigestItem;
  onMark: (isRead: boolean) => void;
  onRate: (isUseful: boolean | null) => void;
}

function Article({ item, onMark, onRate }: ArticleProps) {
  const { t } = useTranslation();
  const { title, url, source, summary, isRead } = item;
  const open = () => {
    if (!isRead) onMark(true);
  };

  return (
    <article className="flex flex-col items-start gap-3 py-5 sm:flex-row sm:justify-between sm:gap-6">
      <div className="min-w-0">
        <h2 className={cn('text-base', isRead && 'text-muted-foreground font-normal')}>
          <a
            href={url}
            target="_blank"
            rel="noopener noreferrer"
            onClick={open}
            // The middle button also opens it.
            onAuxClick={({ button }) => button === 1 && open()}
            className="underline-offset-4 hover:underline"
          >
            {title}
            <span className="sr-only">{` (${t('digest.newTab')})`}</span>
          </a>
        </h2>
        {!isRead && (
          <p className={cn('mt-1', !summary && 'text-muted-foreground')}>
            {summary || t('digest.noSummary')}
          </p>
        )}
        <p className="text-muted-foreground mt-1 text-sm">{source}</p>
        {isRead && (
          <div role="group" aria-label={t('rating.group', { title })} className="mt-2 flex gap-2">
            {[true, false].map((answer) => (
              <Button
                key={String(answer)}
                variant={item.isUseful === answer ? 'secondary' : 'ghost'}
                size="sm"
                aria-pressed={item.isUseful === answer}
                // A second click takes the opinion back.
                onClick={() => onRate(item.isUseful === answer ? null : answer)}
              >
                {t(answer ? 'rating.useful' : 'rating.useless')}
              </Button>
            ))}
          </div>
        )}
      </div>
      <Button
        variant="outline"
        size="sm"
        onClick={() => onMark(!isRead)}
        aria-label={t(isRead ? 'digest.markUnreadTitle' : 'digest.markReadTitle', { title })}
      >
        {t(isRead ? 'digest.markUnread' : 'digest.markRead')}
      </Button>
    </article>
  );
}
