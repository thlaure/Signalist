import { useState, type FormEvent } from 'react';
import Alert from '@mui/material/Alert';
import AlertTitle from '@mui/material/AlertTitle';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Stack from '@mui/material/Stack';
import TextField from '@mui/material/TextField';
import Typography from '@mui/material/Typography';
import { useTranslation } from 'react-i18next';
import { useAgentKeys, type AgentKey } from '../../hooks/useAgentKeys';
import { formatDateTime, formatDay } from '../../lib/dates';
import { errorMessage } from '../../lib/errors';
import ConfirmDialog from '../Common/ConfirmDialog';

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
    <Stack component="section" spacing={2}>
      <Typography variant="h6" component="h2">
        {t('agents.title')}
      </Typography>
      <Typography color="text.secondary">{t('agents.help')}</Typography>
      {error && <Alert severity="error">{errorMessage(error, t)}</Alert>}
      {create.isError && (
        <Alert severity="error">
          {errorMessage(create.error, t, 'agents.createFailed')}
        </Alert>
      )}
      {create.data && list.data && (
        <NewKey url={list.data.url} token={create.data.token} />
      )}
      {keys.length > 0 && (
        <Stack component="ul" spacing={1} sx={{ listStyle: 'none', p: 0, m: 0 }}>
          {keys.map((key) => (
            <KeyRow key={key.id} agentKey={key} onRevoke={() => setRevoking(key)} />
          ))}
        </Stack>
      )}
      <Stack
        component="form"
        onSubmit={handleSubmit}
        direction={{ xs: 'column', sm: 'row' }}
        spacing={2}
        alignItems={{ sm: 'flex-start' }}
      >
        <TextField
          fullWidth
          required
          label={t('agents.name')}
          value={name}
          disabled={isFull}
          helperText={t(isFull ? 'agents.full' : 'agents.nameExample')}
          onChange={(event) => setName(event.target.value)}
          slotProps={{ htmlInput: { maxLength: 60 } }}
        />
        <Button
          type="submit"
          variant="outlined"
          disabled={!name.trim() || isFull}
          loading={create.isPending}
          sx={{ minHeight: 56, flexShrink: 0 }}
        >
          {t('agents.create')}
        </Button>
      </Stack>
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
    </Stack>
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
    <Alert severity="warning" role="status">
      <AlertTitle>{t('agents.onceTitle')}</AlertTitle>
      {t('agents.onceHelp')}
      <Box
        component="code"
        sx={{ display: 'block', my: 1, overflowWrap: 'anywhere', userSelect: 'all' }}
      >
        {command}
      </Box>
      <Button size="small" variant="contained" onClick={() => void copy()}>
        {t(isCopied ? 'agents.copied' : 'agents.copy')}
      </Button>
      <Typography variant="body2" mt={1} sx={{ overflowWrap: 'anywhere' }}>
        {t('agents.otherAgents', { url })}
      </Typography>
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
    <Stack component="li" direction="row" alignItems="center" spacing={1}>
      <Box sx={{ flexGrow: 1, minWidth: 0, overflowWrap: 'anywhere' }}>
        <Typography>{name}</Typography>
        <Typography variant="body2" color="text.secondary">
          {usage}
          {' · '}
          {t('agents.expires', {
            date: formatDay(expiresAt.slice(0, 10), i18n.language),
          })}
        </Typography>
      </Box>
      <Button
        color="error"
        onClick={onRevoke}
        aria-label={t('agents.revokeKey', { name })}
      >
        {t('agents.revoke')}
      </Button>
    </Stack>
  );
}
