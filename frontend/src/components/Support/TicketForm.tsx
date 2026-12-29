import { useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import type { useSupport } from '../../hooks/useSupport';
import { errorMessage } from '../../lib/errors';
import { similarTickets, type Ticket, type TicketKind } from '../../lib/tickets';
import FormField from '../Common/FormField';
import TextArea from '../Common/TextArea';
import TicketList from './TicketList';

const KINDS: TicketKind[] = ['bug', 'idea'];

interface TicketFormProps {
  tickets: Ticket[];
  create: ReturnType<typeof useSupport>['create'];
  isVoting: boolean;
  onVote: (id: string, wanted: boolean) => void;
}

/** Shows what looks like the title being typed, so that people vote instead of repeating. */
export default function TicketForm({ tickets, create, isVoting, onVote }: TicketFormProps) {
  const { t } = useTranslation();
  const [kind, setKind] = useState<TicketKind>('bug');
  const [title, setTitle] = useState('');
  const [body, setBody] = useState('');
  const similar = similarTickets(title, tickets);

  const handleSubmit = (event: FormEvent) => {
    event.preventDefault();
    if (!title.trim() || !body.trim()) return;
    create.mutate(
      { kind, title: title.trim(), body: body.trim() },
      {
        onSuccess: () => {
          setTitle('');
          setBody('');
        },
      }
    );
  };

  return (
    <form onSubmit={handleSubmit} className="space-y-4">
      <p className="text-muted-foreground text-sm">{t('help.public')}</p>
      <fieldset className="flex flex-wrap items-center gap-x-6 gap-y-2">
        <legend className="mb-1.5 text-sm font-medium">{t('help.kind')}</legend>
        {KINDS.map((value) => (
          <label key={value} className="flex items-center gap-2 py-1">
            <input
              type="radio"
              name="kind"
              className="accent-primary size-4"
              checked={kind === value}
              onChange={() => setKind(value)}
            />
            {t(`help.kind_${value}`)}
          </label>
        ))}
      </fieldset>
      <FormField
        label={t('help.ticketTitle')}
        help={t('help.ticketTitleExample')}
        required
        maxLength={100}
        value={title}
        onChange={(event) => setTitle(event.target.value)}
      />
      {similar.length > 0 && (
        <section aria-live="polite" className="bg-muted rounded-xl px-4 pt-4 pb-1">
          <p className="text-sm font-medium">{t('help.similar')}</p>
          <TicketList tickets={similar} isBusy={isVoting} onVote={onVote} />
        </section>
      )}
      <TextArea
        label={t('help.body')}
        help={kind === 'bug' ? t('help.bodyHelp') : undefined}
        required
        maxLength={3000}
        value={body}
        onChange={(event) => setBody(event.target.value)}
      />
      {create.isError && (
        <Alert variant="destructive">
          {errorMessage(create.error, t, 'help.sendFailed')}
        </Alert>
      )}
      {create.isSuccess && (
        <Alert variant="success" role="status">
          {t('help.sent')}
        </Alert>
      )}
      <Button type="submit" loading={create.isPending}>
        {t('help.send')}
      </Button>
    </form>
  );
}
