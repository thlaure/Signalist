import { useState, type FormEvent, type KeyboardEvent } from 'react';
import Alert from '@mui/material/Alert';
import Button from '@mui/material/Button';
import Chip from '@mui/material/Chip';
import LinearProgress from '@mui/material/LinearProgress';
import Paper from '@mui/material/Paper';
import Stack from '@mui/material/Stack';
import TextField from '@mui/material/TextField';
import Typography from '@mui/material/Typography';
import { useTranslation } from 'react-i18next';
import type { Screen } from '../../lib/screen';

const EXAMPLES = ['screen.example1', 'screen.example2', 'screen.example3'];

interface ScreenRequestProps {
  trial: Screen | null;
  isDrawing: boolean;
  autoFocus: boolean;
  /** Calls back once the server has the words. */
  onAsk: (words: string, onAccepted: () => void) => void;
  onDrop: () => void;
  onCancel: () => void;
}

/** Where people say what they want to change, for the first time or on top of a trial. */
export default function ScreenRequest({
  trial,
  isDrawing,
  autoFocus,
  onAsk,
  onDrop,
  onCancel,
}: ScreenRequestProps) {
  const { t } = useTranslation();
  const [words, setWords] = useState<string | null>(null);
  const isRefining = trial?.status === 'trial';
  // After a failure the words come back, to say them another way.
  const value = words ?? (isRefining ? '' : (trial?.requests.at(-1) ?? ''));

  const handleSubmit = (event: FormEvent) => {
    event.preventDefault();
    if (value.trim() && !isDrawing) onAsk(value.trim(), () => setWords(null));
  };
  const handleKeyDown = (event: KeyboardEvent<HTMLElement>) => {
    if (event.key !== 'Enter' || event.nativeEvent.isComposing) return;
    handleSubmit(event);
  };

  return (
    <Paper variant="outlined" component="form" onSubmit={handleSubmit} sx={{ p: 2 }}>
      <Stack spacing={2}>
        <Stack direction={{ xs: 'column', sm: 'row' }} spacing={2} alignItems={{ sm: 'flex-start' }}>
          <TextField
            autoFocus={autoFocus}
            fullWidth
            required
            multiline
            maxRows={4}
            label={t(isRefining ? 'screen.more' : 'screen.words')}
            value={value}
            helperText={t('screen.help')}
            onChange={(event) => setWords(event.target.value)}
            onKeyDown={handleKeyDown}
            // Read-only rather than disabled: the cursor stays there while the AI writes.
            slotProps={{ htmlInput: { maxLength: 300, readOnly: isDrawing } }}
          />
          <Button
            type="submit"
            variant={isRefining ? 'outlined' : 'contained'}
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
        {trial?.status === 'failed' && !isDrawing && (
          <Alert severity="warning">{t('screen.failed')}</Alert>
        )}
        <Button size="small" onClick={trial ? onDrop : onCancel} sx={{ alignSelf: 'flex-start' }}>
          {t(trial ? 'screen.drop' : 'common.cancel')}
        </Button>
      </Stack>
    </Paper>
  );
}
