import { useMemo, useState, type ReactNode } from 'react';
import { SlidersHorizontalIcon } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { useDigestTitle } from '../../hooks/useDigestTitle';
import { usePrivacy } from '../../hooks/usePrivacy';
import { useScreen } from '../../hooks/useScreen';
import { formatDay } from '../../lib/dates';
import type { Digest } from '../../lib/digest';
import { errorMessage } from '../../lib/errors';
import { dropTrialState, keepTrialState, screenArticles, type Screen } from '../../lib/screen';
import ConfirmDialog from '../Common/ConfirmDialog';
import LoadingSpinner from '../Common/LoadingSpinner';
import ScreenFrame from './ScreenFrame';
import ScreenRequest from './ScreenRequest';

interface AdaptableScreenProps {
  digests: Digest[];
  /** The screen of a team, seen by all its members. */
  teamId?: string;
  canEdit?: boolean;
  /** Stays above the screen, whatever the AI writes. */
  heading: ReactNode;
  intro: ReactNode;
  /** The original screen. */
  children: ReactNode;
}

/** The same screen can get new code after a correction. */
const versionOf = (screen: Screen) => `${screen.id}:${screen.code}`;

/**
 * A screen people can change while they use it: they say what they need, an AI writes the screen,
 * they try it alone, then keep it or drop it.
 */
export default function AdaptableScreen({
  digests,
  teamId,
  canEdit = true,
  heading,
  intro,
  children,
}: AdaptableScreenProps) {
  const { t, i18n } = useTranslation();
  const titleOf = useDigestTitle();
  const { profile } = usePrivacy();
  const { screens, ask, keep, drop, reportFailure, restoreOriginal } = useScreen(teamId);
  // Null until the user opens or closes the request: then the cursor follows them.
  const [isEditing, setIsEditing] = useState<boolean | null>(null);
  const [showsBefore, setShowsBefore] = useState(false);
  const [isRestoring, setIsRestoring] = useState(false);
  const [missing, setMissing] = useState<{ version: string; titles: string[] } | null>(null);
  const [broken, setBroken] = useState<string | null>(null);

  // Marking an article as read or useful does not change the screen.
  const readable = JSON.stringify(digests, (key, value) =>
    key === 'isRead' || key === 'isUseful' ? undefined : value
  );
  const articles = useMemo(
    () => screenArticles(JSON.parse(readable), titleOf, (day) => formatDay(day, i18n.language)),
    // The same emails must not draw the screen again: the page refreshes them often.
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [readable, i18n.language]
  );

  if (screens.isPending || profile.isPending) {
    return (
      <div className="space-y-4">
        {heading}
        {intro}
        <LoadingSpinner />
      </div>
    );
  }
  if (!screens.data || !profile.data) {
    return (
      <div className="space-y-4">
        {heading}
        {intro}
        <Alert variant="warning">
          {t('screen.loadFailed')}
          <Button
            variant="outline"
            size="sm"
            onClick={() => [screens, profile].forEach((query) => query.isError && void query.refetch())}
          >
            {t('common.retry')}
          </Button>
        </Alert>
        {children}
      </div>
    );
  }

  const scope = `${profile.data.id}:${teamId ?? 'own'}`;
  const kept = screens.data.screen;
  const trial = canEdit ? screens.data.trial : null;
  const isDrawing = ask.isPending || trial?.status === 'pending';
  const isTrialReady = trial?.status === 'trial' && !isDrawing;
  const changed = trial ?? kept;
  // Before the trial: the kept screen. Before the kept screen: the original.
  const shown = showsBefore ? (trial ? kept : null) : changed;
  const isBroken = shown !== null && broken === versionOf(shown);
  const canRun = shown !== null && shown.code !== null && !isBroken;
  const actions = [ask, keep, drop, restoreOriginal];
  const error = actions.find((action) => action.isError)?.error;

  const start = (action: () => void) => {
    [...actions, reportFailure].forEach((mutation) => mutation.reset());
    setShowsBefore(false);
    setBroken(null);
    action();
  };
  const close = () => setIsEditing(false);
  const handleFailure = (screen: Screen, reason: string) => {
    const markBroken = () => setBroken(versionOf(screen));
    if (screen === trial && isTrialReady) {
      reportFailure.mutate({ id: screen.id, error: reason }, { onError: markBroken });
    } else markBroken();
  };
  const restore = () =>
    start(() => restoreOriginal.mutate(undefined, { onSettled: () => setIsRestoring(false) }));

  return (
    <div className="space-y-4">
      <div role="status" className="sr-only">
        {isDrawing && t('screen.drawing')}
        {isTrialReady && t('screen.trialReady')}
      </div>

      <div className="flex flex-wrap items-center justify-between gap-2">
        {heading}
        {canEdit && screens.data.available && !isEditing && !trial && (
          <Button
            variant="outline"
            size="sm"
            autoFocus={isEditing === false}
            onClick={() => setIsEditing(true)}
          >
            <SlidersHorizontalIcon aria-hidden />
            {t('screen.change')}
          </Button>
        )}
      </div>
      {intro}

      {canEdit && screens.data.available && (isEditing || trial) && (
        <ScreenRequest
          trial={trial}
          isDrawing={isDrawing}
          autoFocus={isEditing === true}
          onAsk={(words, onAccepted) =>
            start(() => {
              // What is left from a trial dropped on another device.
              if (!trial) dropTrialState(scope);
              ask.mutate(words, { onSuccess: onAccepted });
            })
          }
          onDrop={() =>
            start(() => {
              if (trial?.status === 'trial') dropTrialState(scope);
              drop.mutate(undefined, { onSuccess: close });
            })
          }
          onCancel={() => setIsEditing(false)}
        />
      )}
      {error && (
        <Alert variant="destructive">
          {errorMessage(error, t, ask.isError ? 'screen.failed' : 'errors.generic')}
        </Alert>
      )}

      {isTrialReady && (
        <Alert role="note">
          <p className="font-semibold">{t(teamId ? 'screen.trialTeam' : 'screen.trial')}</p>
          <div className="flex flex-wrap gap-2">
            <Button
              size="sm"
              loading={keep.isPending}
              disabled={broken === versionOf(trial)}
              onClick={() =>
                start(() =>
                  keep.mutate(undefined, {
                    onSuccess: () => {
                      keepTrialState(scope);
                      close();
                    },
                  })
                )
              }
            >
              {t(teamId ? 'screen.keepTeam' : 'screen.keep')}
            </Button>
            <Button variant="outline" size="sm" onClick={() => setShowsBefore(!showsBefore)}>
              {t(showsBefore ? 'screen.seeTrial' : 'screen.seeCurrent')}
            </Button>
          </div>
        </Alert>
      )}

      {isBroken && (
        <Alert variant="warning">
          {t('screen.broken')}
          <Button variant="outline" size="sm" onClick={() => setBroken(null)}>
            {t('common.retry')}
          </Button>
        </Alert>
      )}
      {canRun ? (
        <>
          <ScreenFrame
            key={`${versionOf(shown)}:${readable}:${i18n.language}`}
            code={shown.code ?? ''}
            articles={articles}
            scope={scope}
            isTrial={shown === trial}
            onMissing={(titles) => setMissing({ version: versionOf(shown), titles })}
            onFailure={(reason) => handleFailure(shown, reason)}
          />
          {missing?.version === versionOf(shown) && missing.titles.length > 0 && (
            <MissingArticles titles={missing.titles} />
          )}
        </>
      ) : (
        children
      )}

      {kept && !trial && (
        <div className="text-muted-foreground space-y-2 text-sm">
          <p>{t(teamId ? 'screen.keptTeam' : 'screen.kept', { request: kept.requests.at(-1) })}</p>
          <div className="flex flex-wrap gap-2">
            <Button variant="outline" size="sm" onClick={() => setShowsBefore(!showsBefore)}>
              {t(showsBefore ? 'screen.seeChanged' : 'screen.seeOriginal')}
            </Button>
            {canEdit && (
              <Button
                variant="ghost"
                size="sm"
                loading={restoreOriginal.isPending}
                onClick={() => (teamId ? setIsRestoring(true) : restore())}
              >
                {t('screen.restore')}
              </Button>
            )}
          </div>
        </div>
      )}
      <ConfirmDialog
        open={isRestoring}
        title={t('screen.restoreTitle')}
        text={t('screen.restoreHelp')}
        action={t('screen.restore')}
        isPending={restoreOriginal.isPending}
        onCancel={() => setIsRestoring(false)}
        onConfirm={restore}
      />
    </div>
  );
}

/** The code may hide articles by mistake: this count does not come from the code. */
function MissingArticles({ titles }: { titles: string[] }) {
  const { t } = useTranslation();

  return (
    <details className="text-muted-foreground text-sm">
      <summary>{t('screen.missing', { count: titles.length })}</summary>
      <ul className="mt-2 list-disc pl-5">
        {titles.map((title, index) => (
          <li key={index}>{title}</li>
        ))}
      </ul>
    </details>
  );
}
