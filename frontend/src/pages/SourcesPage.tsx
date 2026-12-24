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
import EmptyState from '../components/Common/EmptyState';
import LoadingSpinner from '../components/Common/LoadingSpinner';
import PageTitle from '../components/Common/PageTitle';
import PausedNotice from '../components/Digest/PausedNotice';
import AddSourceForm from '../components/Source/AddSourceForm';
import SourceHelp from '../components/Source/SourceHelp';
import SourceStatus from '../components/Source/SourceStatus';
import { useSources } from '../hooks/useDigestMvp';
import { usePrivacy } from '../hooks/usePrivacy';
import { activeSources, hasDigestConsents, type Source } from '../lib/digest';
import { errorMessage } from '../lib/errors';

export default function SourcesPage() {
  const { t } = useTranslation();
  const { list, remove, select } = useSources();
  const { profile } = usePrivacy();
  const [selection, setSelection] = useState<string[] | null>(null);
  const [deleting, setDeleting] = useState<Source | null>(null);

  const data = list.data;
  const isPaused = profile.data?.processingRestricted ?? false;
  const active = activeSources(data?.items ?? []);
  const selectedIds = selection ?? active.map((source) => source.id);
  const error = list.error || remove.error || select.error;

  const toggle = (id: string, isSelected: boolean) =>
    setSelection(
      isSelected
        ? [...selectedIds, id]
        : selectedIds.filter((selectedId) => selectedId !== id)
    );

  const confirmDelete = () => {
    if (!deleting) return;
    remove.mutate(deleting.id, {
      onSuccess: () => setSelection(null),
      onSettled: () => setDeleting(null),
    });
  };

  return (
    <Stack spacing={3} sx={{ maxWidth: 850, mx: 'auto' }}>
      <PageTitle title={t('sources.title')} />
      <div>
        <Typography variant="h4" component="h1" gutterBottom>
          {t('sources.title')}
        </Typography>
        <Typography color="text.secondary">{t('sources.help')}</Typography>
      </div>

      {isPaused && <PausedNotice />}
      {profile.data && !isPaused && !hasDigestConsents(profile.data) && (
        <Alert
          severity="warning"
          role="status"
          action={
            <Button component={RouterLink} to="/digests" color="inherit">
              {t('sources.deliveryLink')}
            </Button>
          }
        >
          {t('sources.deliveryOff')}
        </Alert>
      )}
      {error && <Alert severity="error">{errorMessage(error, t)}</Alert>}
      {list.isPending && <LoadingSpinner />}

      {data && (
        <>
          {data.selectionRequired && (
            <Alert severity="warning">
              {t('sources.selectionRequired', { limit: data.limit })}
            </Alert>
          )}
          <AddSourceForm sources={data} />
          <Typography variant="body2" color="text.secondary">
            {t('sources.quota', { active: active.length, limit: data.limit })}
            {' · '}
            <Link component={RouterLink} to="/billing">
              {t('sources.seePlans')}
            </Link>
          </Typography>

          {data.items.length === 0 ? (
            <EmptyState title={t('sources.empty')} />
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
                  onToggle={(isSelected) => toggle(source.id, isSelected)}
                  onDelete={() => setDeleting(source)}
                />
              ))}
            </Stack>
          )}

          {(selection !== null || data.selectionRequired) && (
            <Button
              variant="contained"
              disabled={selection === null || selectedIds.length > data.limit}
              loading={select.isPending}
              onClick={() =>
                select.mutate(selectedIds, {
                  onSuccess: () => setSelection(null),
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
      >
        <DialogTitle id="delete-source-title">
          {t('sources.deleteTitle')}
        </DialogTitle>
        <DialogContent>{t('sources.deleteHelp')}</DialogContent>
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
  onToggle: (isSelected: boolean) => void;
  onDelete: () => void;
}

function SourceRow({
  source,
  isSelected,
  disabled,
  onToggle,
  onDelete,
}: SourceRowProps) {
  const { t } = useTranslation();
  const { title, url } = source;

  return (
    <Paper component="li" variant="outlined" sx={{ p: 2 }}>
      <Stack direction="row" spacing={1} alignItems="flex-start">
        <Checkbox
          checked={isSelected}
          disabled={disabled}
          onChange={(_, checked) => onToggle(checked)}
          slotProps={{ input: { 'aria-label': t('sources.useSource', { title }) } }}
          sx={{ mt: -1, ml: -1 }}
        />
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
        <Button
          color="error"
          disabled={disabled}
          onClick={onDelete}
          aria-label={t('sources.deleteSource', { title })}
        >
          {t('common.delete')}
        </Button>
      </Stack>
      <Box mt={2}>
        <SourceHelp source={source} />
      </Box>
    </Paper>
  );
}
