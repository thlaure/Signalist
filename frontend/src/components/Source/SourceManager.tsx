import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { useSources } from '../../hooks/useDigestMvp';
import { activeSources, type Source } from '../../lib/digest';
import { errorMessage } from '../../lib/errors';
import ConfirmDialog from '../Common/ConfirmDialog';
import LoadingSpinner from '../Common/LoadingSpinner';
import TextLink from '../Common/TextLink';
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
  // Only used when the user has to choose: otherwise a switch is saved at once.
  // Only what they changed: the list can change meanwhile.
  const [changes, setChanges] = useState<Record<string, boolean>>({});
  const [deleting, setDeleting] = useState<Source | null>(null);

  const error = list.error || remove.error || select.error;
  if (!list.data) {
    return error ? (
      <Alert variant="destructive">{errorMessage(error, t)}</Alert>
    ) : (
      <LoadingSpinner />
    );
  }

  const { items, limit, selectionRequired } = list.data;
  const saved = activeSources(items);
  const chosen = items
    .filter((source) => (selectionRequired ? changes[source.id] : undefined) ?? saved.includes(source))
    .map(({ id }) => id);
  const activeIds = select.isPending ? select.variables : chosen;
  const isFull = activeIds.length >= limit;

  const toggle = (id: string, isActive: boolean) => {
    if (selectionRequired) {
      setChanges((previous) => ({ ...previous, [id]: isActive }));
    } else {
      const others = activeIds.filter((other) => other !== id);
      select.mutate(isActive ? [...others, id] : others);
    }
  };

  return (
    <div className="space-y-6">
      {error && <Alert variant="destructive">{errorMessage(error, t)}</Alert>}
      {selectionRequired && (
        <Alert variant="warning">{t('sources.selectionRequired', { limit })}</Alert>
      )}
      {canEdit && <AddSourceForm sources={list.data} teamId={teamId} />}

      {items.length === 0 ? (
        <p className="text-muted-foreground">
          {t(teamId ? 'teams.noSource' : 'sources.empty')}
        </p>
      ) : (
        <section className="space-y-2">
          <p className="text-muted-foreground text-sm">
            {t('sources.quota', { active: activeIds.length, limit })}
            {!teamId && isFull && (
              <>
                {' · '}
                <TextLink to="/settings#plan">{t('sources.seePlans')}</TextLink>
              </>
            )}
          </p>
          <ul className="divide-y border-y">
            {items.map((source) => (
              <SourceRow
                key={source.id}
                source={source}
                isActive={activeIds.includes(source.id)}
                isFull={isFull}
                isBusy={select.isPending || remove.isPending}
                canEdit={canEdit}
                onToggle={(isActive) => toggle(source.id, isActive)}
                onDelete={() => setDeleting(source)}
              />
            ))}
          </ul>
        </section>
      )}

      {canEdit && selectionRequired && (
        <Button
          disabled={Object.keys(changes).length === 0 || activeIds.length > limit}
          loading={select.isPending}
          onClick={() => select.mutate(activeIds, { onSuccess: () => setChanges({}) })}
        >
          {t('sources.saveSelection')}
        </Button>
      )}

      <ConfirmDialog
        open={deleting !== null}
        title={t('sources.deleteTitle', { title: deleting?.title })}
        text={t('sources.deleteHelp')}
        action={t('common.delete')}
        isPending={remove.isPending}
        onCancel={() => setDeleting(null)}
        onConfirm={() =>
          deleting &&
          remove.mutate(deleting.id, {
            onSuccess: () => setChanges({}),
            onSettled: () => setDeleting(null),
          })
        }
      />
    </div>
  );
}

interface SourceRowProps {
  source: Source;
  isActive: boolean;
  isFull: boolean;
  isBusy: boolean;
  canEdit: boolean;
  onToggle: (isActive: boolean) => void;
  onDelete: () => void;
}

function SourceRow({
  source,
  isActive,
  isFull,
  isBusy,
  canEdit,
  onToggle,
  onDelete,
}: SourceRowProps) {
  const { t } = useTranslation();
  const { id, title, url, status, errorCode } = source;
  // The switch already says it to those who have one.
  const isOnlyPaused = status === 'paused' && errorCode !== 'duplicate';

  return (
    <li className="space-y-3 py-4">
      <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
        <div className="min-w-0 basis-60 grow">
          <p className="font-medium">{title}</p>
          {title !== url && (
            <p className="text-muted-foreground text-sm">{url}</p>
          )}
        </div>
        {!(canEdit && isOnlyPaused) && <SourceStatus source={source} />}
        {canEdit && (
          <div className="flex items-center gap-4">
            <div className="flex items-center gap-2">
              <Switch
                id={`source-${id}`}
                checked={isActive}
                disabled={isBusy || (!isActive && isFull)}
                onCheckedChange={onToggle}
                aria-label={t('sources.activeSource', { title })}
              />
              <Label htmlFor={`source-${id}`} className="font-normal">
                {t('sources.active')}
              </Label>
            </div>
            <Button
              variant="ghost"
              size="sm"
              disabled={isBusy}
              onClick={onDelete}
              aria-label={t('sources.deleteSource', { title })}
            >
              {t('common.delete')}
            </Button>
          </div>
        )}
      </div>
      <SourceHelp source={source} />
    </li>
  );
}
