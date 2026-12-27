import { useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { useAgentKeys, type AgentKey } from '../../hooks/useAgentKeys';
import { formatDateTime, formatDay } from '../../lib/dates';
import { errorMessage } from '../../lib/errors';
import ConfirmDialog from '../Common/ConfirmDialog';
import FormField from '../Common/FormField';

const MAX_KEYS = 5;

function connectCommand(url: string, token: string): string {
  return `claude mcp add --transport http signalist ${url} --header "Authorization: Bearer ${token}"`;
}

export default function AgentKeys() {
  const { t } = useTranslation();
  const { list, create, revoke } = useAgentKeys();
  const [name, setName] = useState('');
  const [revoking, setRevoking] = useState<AgentKey | null>(null);

  const keys = list.data?.items ?? [];
  const isFull = keys.length >= MAX_KEYS;
  const error = list.error || revoke.error;

  const handleSubmit = (event: FormEvent) => {
    event.preventDefault();
    create.mutate(name.trim(), { onSuccess: () => setName('') });
  };

  return (
    <section className="space-y-4">
      <div className="space-y-1">
        <h2>{t('agents.title')}</h2>
        <p className="text-muted-foreground text-sm">{t('agents.help')}</p>
      </div>
      {error && <Alert variant="destructive">{errorMessage(error, t)}</Alert>}
      {create.isError && (
        <Alert variant="destructive">
          {errorMessage(create.error, t, 'agents.createFailed')}
        </Alert>
      )}
      {create.data && list.data && (
        <NewKey url={list.data.url} token={create.data.token} />
      )}
      {keys.length > 0 && (
        <ul className="divide-y border-y">
          {keys.map((key) => (
            <KeyRow key={key.id} agentKey={key} onRevoke={() => setRevoking(key)} />
          ))}
        </ul>
      )}
      <form onSubmit={handleSubmit}>
        <FormField
          required
          label={t('agents.name')}
          help={isFull ? t('agents.full') : undefined}
          placeholder={t('agents.nameExample')}
          value={name}
          disabled={isFull}
          onChange={(event) => setName(event.target.value)}
          maxLength={60}
          action={
            <Button
              type="submit"
              variant="outline"
              disabled={!name.trim() || isFull}
              loading={create.isPending}
            >
              {t('agents.create')}
            </Button>
          }
        />
      </form>
      <ConfirmDialog
        open={revoking !== null}
        title={t('agents.revokeTitle', { name: revoking?.name })}
        text={t('agents.revokeHelp')}
        action={t('agents.revoke')}
        isPending={revoke.isPending}
        onCancel={() => setRevoking(null)}
        onConfirm={() =>
          revoking &&
          revoke.mutate(revoking.id, {
            onSuccess: () => {
              // Its command would no longer work.
              if (create.data?.id === revoking.id) create.reset();
            },
            onSettled: () => setRevoking(null),
          })
        }
      />
    </section>
  );
}

function NewKey({ url, token }: { url: string; token: string }) {
  const { t } = useTranslation();
  const [isCopied, setIsCopied] = useState(false);
  const command = connectCommand(url, token);

  // Without clipboard access the command stays there to be selected by hand.
  const copy = () =>
    navigator.clipboard.writeText(command).then(
      () => setIsCopied(true),
      () => undefined
    );

  return (
    <Alert variant="warning" role="status">
      <div className="w-full space-y-2">
        <p className="font-semibold">{t('agents.onceTitle')}</p>
        <p>{t('agents.onceHelp')}</p>
        <code className="bg-background block rounded-md p-2 text-xs wrap-anywhere select-all">
          {command}
        </code>
        <Button size="sm" onClick={() => void copy()}>
          {t(isCopied ? 'agents.copied' : 'agents.copy')}
        </Button>
        <p className="wrap-anywhere">{t('agents.otherAgents', { url })}</p>
      </div>
    </Alert>
  );
}

function KeyRow({ agentKey, onRevoke }: { agentKey: AgentKey; onRevoke: () => void }) {
  const { t, i18n } = useTranslation();
  const { name, lastUsedAt, expiresAt } = agentKey;
  const usage = lastUsedAt
    ? t('agents.lastUsed', { date: formatDateTime(lastUsedAt, i18n.language) })
    : t('agents.neverUsed');

  return (
    <li className="flex items-center justify-between gap-3 py-3">
      <div className="min-w-0">
        <p>{name}</p>
        <p className="text-muted-foreground text-sm">
          {usage}
          {' · '}
          {t('agents.expires', {
            date: formatDay(expiresAt.slice(0, 10), i18n.language),
          })}
        </p>
      </div>
      <Button
        variant="ghost"
        size="sm"
        onClick={onRevoke}
        aria-label={t('agents.revokeKey', { name })}
      >
        {t('agents.revoke')}
      </Button>
    </li>
  );
}
