import { useId, useState, type FormEvent, type KeyboardEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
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
  const id = useId();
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
    <form onSubmit={handleSubmit} className="bg-muted space-y-3 rounded-xl p-4">
      <Label htmlFor={id} className="block">{t(isRefining ? 'screen.more' : 'screen.words')}</Label>
      {!trial && !isDrawing && (
        <div className="flex flex-wrap gap-2">
          {EXAMPLES.map((key) => (
            <Button key={key} variant="outline" size="sm" onClick={() => setWords(t(key))}>
              {t(key)}
            </Button>
          ))}
        </div>
      )}
      <Textarea
        id={id}
        autoFocus={autoFocus}
        required
        rows={1}
        maxLength={300}
        className="bg-background"
        value={value}
        // Read-only rather than disabled: the cursor stays there while the AI writes.
        readOnly={isDrawing}
        onChange={(event) => setWords(event.target.value)}
        onKeyDown={handleKeyDown}
        aria-describedby={`${id}-help`}
      />
      <p id={`${id}-help`} className="text-muted-foreground text-sm">
        {t(isDrawing ? 'screen.drawing' : 'screen.help')}
      </p>
      {trial?.status === 'failed' && !isDrawing && (
        <Alert variant="warning">{t('screen.failed')}</Alert>
      )}
      <div className="flex flex-wrap gap-2">
        <Button type="submit" size="sm" disabled={!value.trim()} loading={isDrawing}>
          {t('screen.try')}
        </Button>
        <Button variant="ghost" size="sm" onClick={trial ? onDrop : onCancel}>
          {t(trial ? 'screen.drop' : 'common.cancel')}
        </Button>
      </div>
    </form>
  );
}
