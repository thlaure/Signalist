import { useMemo, useState, type FormEvent, type ReactNode } from 'react';
import Alert from '@mui/material/Alert';
import AlertTitle from '@mui/material/AlertTitle';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Chip from '@mui/material/Chip';
import LinearProgress from '@mui/material/LinearProgress';
import Paper from '@mui/material/Paper';
import Stack from '@mui/material/Stack';
import TextField from '@mui/material/TextField';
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
import { screenArticles, type Screen } from '../../lib/screen';
import ScreenFrame from './ScreenFrame';

const EXAMPLES = ['screen.example1', 'screen.example2', 'screen.example3'];

interface AdaptableScreenProps {
  digests: Digest[];
  /** The screen of a team, seen by all its members. */
  teamId?: string;
  canEdit?: boolean;
  /** The original screen. */
  children: ReactNode;
}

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
  const [isEditing, setIsEditing] = useState(false);
  const [showsCurrent, setShowsCurrent] = useState(false);
  const [missing, setMissing] = useState<string[]>([]);
  const [broken, setBroken] = useState<string | null>(null);

  const readable = digests.filter(({ items }) => items.length > 0);
  const articles = useMemo(
    () => screenArticles(readable, titleOf, (day) => formatDay(day, i18n.language)),
    // A refresh that brings nothing new must not draw the screen again.
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [JSON.stringify(readable), i18n.language]
  );

  const kept = screens.data?.screen ?? null;
  const trial = canEdit ? (screens.data?.trial ?? null) : null;
  const isDrawing = ask.isPending || trial?.status === 'pending';
  const isTrialReady = trial?.status === 'trial' && !isDrawing;
  const shown = isTrialReady && !showsCurrent ? trial : kept;
  const actions = [ask, keep, drop, restoreOriginal];
  const error = actions.find((action) => action.isError)?.error;

  const start = (action: () => void) => {
    actions.forEach((mutation) => mutation.reset());
    setShowsCurrent(false);
    setBroken(null);
    action();
  };
  const handleFailure = (screen: Screen, reason: string) => {
    if (screen === trial) reportFailure.mutate({ id: screen.id, error: reason });
    else setBroken(screen.id);
  };

  if (articles.length === 0) return children;

  const canRun = shown?.code != null && broken !== shown.id;

  return (
    <Stack spacing={2}>
      <Box role="status" sx={visuallyHidden}>
        {isDrawing && t('screen.drawing')}
        {isTrialReady && t('screen.trialReady')}
      </Box>

      {canEdit && screens.data?.available && (
        <Toolbar
          key={trial ? 'open' : 'closed'}
          isOpen={isEditing || trial !== null}
          trial={trial}
          isDrawing={isDrawing}
          onOpen={() => setIsEditing(true)}
          onClose={() => setIsEditing(false)}
          onAsk={(words) => start(() => ask.mutate(words))}
          onDrop={() =>
            start(() => drop.mutate(undefined, { onSuccess: () => setIsEditing(false) }))
          }
        />
      )}
      {error && <Alert severity="error">{errorMessage(error, t, 'screen.failed')}</Alert>}

      {isTrialReady && (
        <Alert severity="info" icon={false}>
          <AlertTitle>{t(teamId ? 'screen.trialTeam' : 'screen.trial')}</AlertTitle>
          <Typography variant="body2">{t('screen.trialHelp')}</Typography>
          <Stack direction="row" flexWrap="wrap" gap={1} mt={1}>
            <Button
              variant="contained"
              loading={keep.isPending}
              onClick={() =>
                start(() => keep.mutate(undefined, { onSuccess: () => setIsEditing(false) }))
              }
            >
              {t(teamId ? 'screen.keepTeam' : 'screen.keep')}
            </Button>
            <Button onClick={() => setShowsCurrent(!showsCurrent)}>
              {t(showsCurrent ? 'screen.seeTrial' : 'screen.seeCurrent')}
            </Button>
          </Stack>
        </Alert>
      )}

      {shown && canRun && (
        <>
          {missing.length > 0 && <MissingArticles titles={missing} />}
          <ScreenFrame
            key={`${shown.id}:${shown.code}:${JSON.stringify(articles)}`}
            screenId={shown.id}
            code={shown.code ?? ''}
            articles={articles}
            scope={`${profile.data?.id ?? 'me'}:${teamId ?? 'own'}`}
            onMissing={setMissing}
            onFailure={(reason) => handleFailure(shown, reason)}
          />
        </>
      )}
      {shown && !canRun && (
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
      {!canRun && children}

      {kept && !isTrialReady && (
        <Box>
          <Typography variant="body2" color="text.secondary">
            {t(teamId ? 'screen.keptTeam' : 'screen.kept', {
              request: kept.requests[kept.requests.length - 1],
            })}
          </Typography>
          {canEdit && (
            <Button
              size="small"
              loading={restoreOriginal.isPending}
              onClick={() => start(() => restoreOriginal.mutate())}
              sx={{ ml: -0.5 }}
            >
              {t('screen.restore')}
            </Button>
          )}
        </Box>
      )}
    </Stack>
  );
}

interface ToolbarProps {
  isOpen: boolean;
  trial: Screen | null;
  isDrawing: boolean;
  onOpen: () => void;
  onClose: () => void;
  onAsk: (words: string) => void;
  onDrop: () => void;
}

function Toolbar({ isOpen, trial, isDrawing, onOpen, onClose, onAsk, onDrop }: ToolbarProps) {
  const { t } = useTranslation();
  const lastRequest = trial?.requests[trial.requests.length - 1] ?? '';
  const hasFailed = trial?.status === 'failed' && !isDrawing;
  const [words, setWords] = useState<string | null>(null);
  // After a failure the words come back, to say them another way.
  const value = words ?? (trial?.status === 'trial' ? '' : lastRequest);

  if (!isOpen) {
    return (
      <Button variant="outlined" startIcon={<TuneIcon />} onClick={onOpen} sx={{ alignSelf: 'flex-start' }}>
        {t('screen.change')}
      </Button>
    );
  }

  const handleSubmit = (event: FormEvent) => {
    event.preventDefault();
    onAsk(value.trim());
    setWords(null);
  };

  return (
    <Paper variant="outlined" component="form" onSubmit={handleSubmit} sx={{ p: 2 }}>
      <Stack spacing={2}>
        <Stack direction={{ xs: 'column', sm: 'row' }} spacing={2} alignItems={{ sm: 'flex-start' }}>
          <TextField
            autoFocus
            fullWidth
            required
            multiline
            maxRows={4}
            label={t(trial?.status === 'trial' ? 'screen.more' : 'screen.words')}
            value={value}
            disabled={isDrawing}
            helperText={t('screen.help')}
            onChange={(event) => setWords(event.target.value.replace(/\n/g, ' '))}
            slotProps={{ htmlInput: { maxLength: 300 } }}
          />
          <Button
            type="submit"
            variant={trial?.status === 'trial' ? 'outlined' : 'contained'}
            disabled={!value.trim()}
            loading={isDrawing}
            sx={{ minHeight: 56, flexShrink: 0 }}
          >
            {t('screen.try')}
          </Button>
        </Stack>
        {!trial && !isDrawing && (
          <Stack direction="row" flexWrap="wrap" gap={1}>
            {EXAMPLES.map((key) => (
              <Chip key={key} variant="outlined" label={t(key)} onClick={() => setWords(t(key))} />
            ))}
          </Stack>
        )}
        {isDrawing && (
          <div>
            <LinearProgress aria-hidden />
            <Typography variant="body2" mt={1}>
              {t('screen.drawing')}
            </Typography>
          </div>
        )}
        {hasFailed && <Alert severity="warning">{t('screen.failed')}</Alert>}
        <Button size="small" onClick={trial ? onDrop : onClose} sx={{ alignSelf: 'flex-start' }}>
          {t(trial ? 'screen.drop' : 'common.cancel')}
        </Button>
      </Stack>
    </Paper>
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
