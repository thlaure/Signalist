import { useTranslation } from 'react-i18next';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { useReadArticles } from '../../hooks/useReadArticles';
import type { DigestItem } from '../../lib/digest';

export default function ArticleList({ items }: { items: DigestItem[] }) {
  const { isRead, toggle } = useReadArticles();

  return (
    <div className="divide-y border-y">
      {items.map((item) => (
        <Article
          key={item.url}
          item={item}
          isRead={isRead(item.url)}
          onToggle={() => toggle(item.url)}
        />
      ))}
    </div>
  );
}

interface ArticleProps {
  item: DigestItem;
  isRead: boolean;
  onToggle: () => void;
}

function Article({ item, isRead, onToggle }: ArticleProps) {
  const { t } = useTranslation();
  const { title, url, source, summary } = item;

  return (
    <article className="flex flex-col items-start gap-3 py-5 sm:flex-row sm:justify-between sm:gap-6">
      <div className="min-w-0">
        <h2 className={cn('text-base', isRead && 'text-muted-foreground font-normal')}>
          <a
            href={url}
            target="_blank"
            rel="noopener noreferrer"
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
      </div>
      <Button
        variant="outline"
        size="sm"
        onClick={onToggle}
        aria-label={t(isRead ? 'digest.markUnreadTitle' : 'digest.markReadTitle', { title })}
      >
        {t(isRead ? 'digest.markUnread' : 'digest.markRead')}
      </Button>
    </article>
  );
}
