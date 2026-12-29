import { ThumbsUpIcon } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import type { Ticket } from '../../lib/tickets';

interface TicketListProps {
  tickets: Ticket[];
  isBusy: boolean;
  onVote: (id: string, wanted: boolean) => void;
}

export default function TicketList({ tickets, isBusy, onVote }: TicketListProps) {
  const { t } = useTranslation();

  return (
    <ul className="divide-y">
      {tickets.map(({ id, kind, title, url, votes, hasVoted }) => (
        <li key={id} className="flex items-center justify-between gap-4 py-3">
          <div className="min-w-0 space-y-1">
            <p className="break-words">
              {url ? (
                <a href={url} target="_blank" rel="noreferrer" className="hover:underline">
                  {title}
                  <span className="sr-only"> ({t('digest.newTab')})</span>
                </a>
              ) : (
                title
              )}
            </p>
            <p className="text-muted-foreground flex flex-wrap items-center gap-2 text-sm">
              <Badge variant={kind === 'bug' ? 'warning' : 'secondary'}>
                {t(`help.kind_${kind}`)}
              </Badge>
              {url ? t('help.votes', { count: votes }) : t('help.pending')}
            </p>
          </div>
          <Button
            size="sm"
            variant={hasVoted ? 'default' : 'outline'}
            aria-pressed={hasVoted}
            aria-label={t('help.voteFor', { title })}
            disabled={isBusy}
            onClick={() => onVote(id, !hasVoted)}
          >
            <ThumbsUpIcon aria-hidden />
            {t('help.vote')}
          </Button>
        </li>
      ))}
    </ul>
  );
}
