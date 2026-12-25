import { useState } from 'react';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Checkbox from '@mui/material/Checkbox';
import Dialog from '@mui/material/Dialog';
import DialogActions from '@mui/material/DialogActions';
import DialogContent from '@mui/material/DialogContent';
import DialogTitle from '@mui/material/DialogTitle';
import Link from '@mui/material/Link';
import Paper from '@mui/material/Paper';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import { Link as RouterLink } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { useSources } from '../../hooks/useDigestMvp';
import { activeSources, type Source } from '../../lib/digest';
import { errorMessage } from '../../lib/errors';
import EmptyState from '../Common/EmptyState';
import LoadingSpinner from '../Common/LoadingSpinner';
import AddSourceForm from './AddSourceForm';
import SourceHelp from './SourceHelp';
import SourceStatus from './SourceStatus';

interface SourceManagerProps {
  /** Set to manage the sources of a team instead of those of the user. */
  teamId?: string;
  canEdit?: boolean;
}

/** Add, choose and delete sources. */
export default function SourceManager({
  teamId,
  canEdit = true,
}: SourceManagerProps) {
  const { t } = useTranslation();
  const { list, remove, select } = useSources(teamId);
  // Only what the user changed: a source added meanwhile keeps its own state.
  const [changes, setChanges] = useState<Record<string, boolean>>({});
  const [deleting, setDeleting] = useState<Source | null>(null);

  const data = list.data;
  const active = activeSources(data?.items ?? []);
  const hasChanges = Object.keys(changes).length > 0;
  const selectedIds = (data?.items ?? [])
    .filter((source) => changes[source.id] ?? active.includes(source))
    .map((source) => source.id);
  const error = list.error || remove.error || select.error;

  const toggle = (id: string, isSelected: boolean) =>
    setChanges((previous) => ({ ...previous, [id]: isSelected }));

  const confirmDelete = () => {
    if (!deleting) return;
    remove.mutate(deleting.id, {
      onSuccess: () => setChanges({}),
      onSettled: () => setDeleting(null),
    });
  };

  return (
    <Stack spacing={3}>
      {error && <Alert severity="error">{errorMessage(error, t)}</Alert>}
      {list.isPending && <LoadingSpinner />}

      {data && (
        <>
          {data.selectionRequired && (
            <Alert severity="warning">
              {t('sources.selectionRequired', { limit: data.limit })}
            </Alert>
          )}
          {canEdit && <AddSourceForm sources={data} teamId={teamId} />}
          <Typography variant="body2" color="text.secondary">
            {t('sources.quota', { active: active.length, limit: data.limit })}
            {!teamId && (
              <>
                {' · '}
                <Link component={RouterLink} to="/billing">
                  {t('sources.seePlans')}
                </Link>
              </>
            )}
          </Typography>

          {data.items.length === 0 ? (
            <EmptyState title={t(teamId ? 'teams.noSource' : 'sources.empty')} />
          ) : (
            <Stack
              component="ul"
              spacing={2}
              sx={{ listStyle: 'none', p: 0, m: 0 }}
            >
              {data.items.map((source) => (
                <SourceRow
                  key={source.id}
                  source={source}
                  isSelected={selectedIds.includes(source.id)}
                  disabled={select.isPending || remove.isPending}
                  canEdit={canEdit}
                  onToggle={(isSelected) => toggle(source.id, isSelected)}
                  onDelete={() => setDeleting(source)}
                />
              ))}
            </Stack>
          )}

          {canEdit && (hasChanges || data.selectionRequired) && (
            <Button
              variant="contained"
              disabled={!hasChanges || selectedIds.length > data.limit}
              loading={select.isPending}
              onClick={() =>
                select.mutate(selectedIds, {
                  onSuccess: () => setChanges({}),
                })
              }
            >
              {t('sources.saveSelection')}
            </Button>
          )}
        </>
      )}

      <Dialog
        open={deleting !== null}
        onClose={() => setDeleting(null)}
        aria-labelledby="delete-source-title"
        aria-describedby="delete-source-help"
      >
        <DialogTitle id="delete-source-title">
          {t('sources.deleteTitle')}
        </DialogTitle>
        <DialogContent id="delete-source-help">
          {t('sources.deleteHelp')}
        </DialogContent>
        <DialogActions>
          <Button onClick={() => setDeleting(null)}>{t('common.cancel')}</Button>
          <Button
            color="error"
            loading={remove.isPending}
            onClick={confirmDelete}
          >
            {t('common.delete')}
          </Button>
        </DialogActions>
      </Dialog>
    </Stack>
  );
}

interface SourceRowProps {
  source: Source;
  isSelected: boolean;
  disabled: boolean;
  canEdit: boolean;
  onToggle: (isSelected: boolean) => void;
  onDelete: () => void;
}

function SourceRow({
  source,
  isSelected,
  disabled,
  canEdit,
  onToggle,
  onDelete,
}: SourceRowProps) {
  const { t } = useTranslation();
  const { title, url } = source;

  return (
    <Paper component="li" variant="outlined" sx={{ p: 2 }}>
      <Stack direction="row" spacing={1} alignItems="flex-start">
        {canEdit && (
          <Checkbox
            checked={isSelected}
            disabled={disabled}
            onChange={(_, checked) => onToggle(checked)}
            slotProps={{ input: { 'aria-label': t('sources.useSource', { title }) } }}
            sx={{ mt: -1, ml: -1 }}
          />
        )}
        <Stack
          spacing={1}
          alignItems="flex-start"
          sx={{ flexGrow: 1, minWidth: 0, overflowWrap: 'anywhere' }}
        >
          <Typography fontWeight={500}>{title}</Typography>
          {title !== url && (
            <Typography variant="body2" color="text.secondary">
              {url}
            </Typography>
          )}
          <SourceStatus source={source} />
        </Stack>
        {canEdit && (
          <Button
            color="error"
            disabled={disabled}
            onClick={onDelete}
            aria-label={t('sources.deleteSource', { title })}
          >
            {t('common.delete')}
          </Button>
        )}
      </Stack>
      <Box mt={2}>
        <SourceHelp source={source} />
      </Box>
    </Paper>
  );
}
