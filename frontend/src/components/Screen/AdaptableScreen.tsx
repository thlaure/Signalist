import { useMemo, useState, type ReactNode } from 'react';
import Alert from '@mui/material/Alert';
import AlertTitle from '@mui/material/AlertTitle';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import TuneIcon from '@mui/icons-material/Tune';
import { visuallyHidden } from '@mui/utils';
import { useTranslation } from 'react-i18next';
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

  const readable = JSON.stringify(digests.filter(({ items }) => items.length > 0));
  const articles = useMemo(
    () => screenArticles(JSON.parse(readable), titleOf, (day) => formatDay(day, i18n.language)),
    // The same emails must not draw the screen again: the page refreshes them often.
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [readable, i18n.language]
  );

  if (articles.length === 0) return children;
  if (screens.isPending || profile.isPending) return <LoadingSpinner />;
  if (!screens.data || !profile.data) {
    return (
      <Stack spacing={2}>
        <Alert
          severity="warning"
          action={
            <Button
              color="inherit"
              onClick={() => [screens, profile].forEach((query) => query.isError && void query.refetch())}
            >
              {t('common.retry')}
            </Button>
          }
        >
          {t('screen.loadFailed')}
        </Alert>
        {children}
      </Stack>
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
    <Stack spacing={2}>
      <Box role="status" sx={visuallyHidden}>
        {isDrawing && t('screen.drawing')}
        {isTrialReady && t('screen.trialReady')}
      </Box>

      {canEdit && screens.data.available && !isEditing && !trial && (
        <Button
          autoFocus={isEditing === false}
          variant="outlined"
          startIcon={<TuneIcon />}
          onClick={() => setIsEditing(true)}
          sx={{ alignSelf: 'flex-start' }}
        >
          {t('screen.change')}
        </Button>
      )}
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
        <Alert severity="error">
          {errorMessage(error, t, ask.isError ? 'screen.failed' : 'errors.generic')}
        </Alert>
      )}

      {isTrialReady && (
        <Alert severity="info" icon={false}>
          <AlertTitle>{t(teamId ? 'screen.trialTeam' : 'screen.trial')}</AlertTitle>
          <Typography variant="body2">{t('screen.trialHelp')}</Typography>
          <Stack direction="row" flexWrap="wrap" gap={1} mt={1}>
            <Button
              variant="contained"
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
            <Button onClick={() => setShowsBefore(!showsBefore)}>
              {t(showsBefore ? 'screen.seeTrial' : 'screen.seeCurrent')}
            </Button>
          </Stack>
        </Alert>
      )}

      {isBroken && (
        <Alert
          severity="warning"
          action={
            <Button color="inherit" onClick={() => setBroken(null)}>
              {t('common.retry')}
            </Button>
          }
        >
          {t('screen.broken')}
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
        <Box>
          <Typography variant="body2" color="text.secondary">
            {t(teamId ? 'screen.keptTeam' : 'screen.kept', { request: kept.requests.at(-1) })}
          </Typography>
          <Stack direction="row" flexWrap="wrap" gap={1} ml={-0.5}>
            <Button size="small" onClick={() => setShowsBefore(!showsBefore)}>
              {t(showsBefore ? 'screen.seeChanged' : 'screen.seeOriginal')}
            </Button>
            {canEdit && (
              <Button
                size="small"
                loading={restoreOriginal.isPending}
                onClick={() => (teamId ? setIsRestoring(true) : restore())}
              >
                {t('screen.restore')}
              </Button>
            )}
          </Stack>
        </Box>
      )}
      <ConfirmDialog
        open={isRestoring}
        title={t('screen.restoreTitle')}
        text={t('screen.restoreHelp')}
        action={t('screen.restoreAction')}
        isPending={restoreOriginal.isPending}
        onCancel={() => setIsRestoring(false)}
        onConfirm={restore}
      />
    </Stack>
  );
}

/** The code may hide articles by mistake: this count does not come from the code. */
function MissingArticles({ titles }: { titles: string[] }) {
  const { t } = useTranslation();

  return (
    <Box component="details">
      <Typography variant="body2" color="text.secondary" component="summary" sx={{ cursor: 'pointer' }}>
        {t('screen.missing', { count: titles.length })}
      </Typography>
      <ul>
        {titles.map((title, index) => (
          <Typography key={index} variant="body2" component="li">
            {title}
          </Typography>
        ))}
      </ul>
    </Box>
  );
}
