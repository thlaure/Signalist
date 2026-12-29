import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import LoadingSpinner from '../components/Common/LoadingSpinner';
import PageTitle from '../components/Common/PageTitle';
import ContactForm from '../components/Support/ContactForm';
import TicketForm from '../components/Support/TicketForm';
import TicketList from '../components/Support/TicketList';
import { useSupport } from '../hooks/useSupport';
import { errorMessage } from '../lib/errors';

const FIRST_TICKETS = 8;

/** What others already reported comes first, then the form, then the private message. */
export default function HelpPage() {
  const { t } = useTranslation();
  const { list, vote, create, contact } = useSupport();
  const [showsAll, setShowsAll] = useState(false);
  const tickets = list.data?.items ?? [];
  const hasMore = !showsAll && tickets.length > FIRST_TICKETS;
  const error = list.error || vote.error;

  const handleVote = (id: string, wanted: boolean) => vote.mutate({ id, wanted });

  return (
    <div className="space-y-6">
      <PageTitle title={t('help.title')} />
      <h1>{t('help.title')}</h1>
      {error && <Alert variant="destructive">{errorMessage(error, t)}</Alert>}
      {list.isPending && <LoadingSpinner />}
      {list.data && (
        <div className="divide-y *:py-8 *:first:pt-0">
          <section className="space-y-2">
            <h2>{t('help.listTitle')}</h2>
            <p className="text-muted-foreground text-sm">
              {t(tickets.length > 0 ? 'help.listHelp' : 'help.empty')}
            </p>
            <TicketList
              tickets={hasMore ? tickets.slice(0, FIRST_TICKETS) : tickets}
              isBusy={vote.isPending}
              onVote={handleVote}
            />
            {hasMore && (
              <Button variant="outline" size="sm" onClick={() => setShowsAll(true)}>
                {t('help.showAll', { count: tickets.length })}
              </Button>
            )}
          </section>
          <section className="space-y-4">
            <h2>{t('help.newTitle')}</h2>
            {list.data.canOpen ? (
              <TicketForm
                tickets={tickets}
                create={create}
                isVoting={vote.isPending}
                onVote={handleVote}
              />
            ) : (
              <p className="text-muted-foreground text-sm">{t('help.unavailable')}</p>
            )}
          </section>
          {list.data.canWrite && (
            <section className="space-y-4">
              <h2>{t('help.contactTitle')}</h2>
              <ContactForm contact={contact} />
            </section>
          )}
        </div>
      )}
    </div>
  );
}
