import { useId, useState, type ChangeEvent, type FormEvent } from 'react';
import { CheckIcon } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import type { useMailTheme } from '../../hooks/useMailTheme';
import { errorMessage } from '../../lib/errors';
import {
  DEFAULT_THEME,
  MAIL_COLORS,
  MAIL_STYLES,
  readLogo,
  type MailTheme,
} from '../../lib/mailTheme';
import FormField from '../Common/FormField';
import MailPreview from './MailPreview';

interface MailThemeFormProps {
  initial: MailTheme;
  teamId?: string;
  /** This person manages other teams, which can get the same look. */
  hasOtherTeams: boolean;
  save: ReturnType<typeof useMailTheme>['save'];
  reset: ReturnType<typeof useMailTheme>['reset'];
}

export default function MailThemeForm({
  initial,
  teamId,
  hasOtherTeams,
  save,
  reset,
}: MailThemeFormProps) {
  const { t } = useTranslation();
  const id = useId();
  const [theme, setTheme] = useState(initial);
  const [everyTeam, setEveryTeam] = useState(false);
  const [isLogoUnreadable, setIsLogoUnreadable] = useState(false);
  const isDefault = JSON.stringify(theme) === JSON.stringify(DEFAULT_THEME);
  const error = save.error || reset.error;

  const change = (part: Partial<MailTheme>) => {
    save.reset();
    reset.reset();
    setTheme((current) => ({ ...current, ...part }));
  };

  const handleLogo = async (event: ChangeEvent<HTMLInputElement>) => {
    const input = event.currentTarget;
    const file = input.files?.[0];
    if (!file) return;
    try {
      change({ logo: await readLogo(file) });
      setIsLogoUnreadable(false);
    } catch {
      setIsLogoUnreadable(true);
    }
    // Choosing the same file again must count as a change.
    input.value = '';
  };

  const handleSubmit = (event: FormEvent) => {
    event.preventDefault();
    save.mutate({ ...theme, everyTeam });
  };

  return (
    <form onSubmit={handleSubmit} className="space-y-6">
      <fieldset>
        <legend className="mb-1.5 text-sm font-medium">{t('mailTheme.style')}</legend>
        <div className="flex flex-wrap gap-2">
          {MAIL_STYLES.map((style) => (
            <label
              key={style}
              className="has-checked:border-primary has-checked:bg-indigo-50 has-focus-visible:outline-2 flex cursor-pointer items-center gap-2 rounded-lg border px-4 py-2 text-sm"
            >
              <input
                type="radio"
                name="style"
                className="accent-primary size-4"
                checked={theme.style === style}
                onChange={() => change({ style })}
              />
              {t(`mailTheme.style_${style}`)}
            </label>
          ))}
        </div>
      </fieldset>

      <fieldset>
        <legend className="mb-1.5 text-sm font-medium">{t('mailTheme.color')}</legend>
        <div className="flex flex-wrap items-center gap-2">
          {Object.entries(MAIL_COLORS).map(([name, color]) => (
            <button
              key={name}
              type="button"
              title={t(`mailTheme.color_${name}`)}
              aria-label={t(`mailTheme.color_${name}`)}
              aria-pressed={theme.color === color}
              className="flex size-10 items-center justify-center rounded-full text-white"
              style={{ backgroundColor: color }}
              onClick={() => change({ color })}
            >
              {theme.color === color && <CheckIcon aria-hidden className="size-5" />}
            </button>
          ))}
          <label className="flex h-10 cursor-pointer items-center gap-2 rounded-lg border px-3 text-sm">
            <input
              type="color"
              className="h-6 w-8 cursor-pointer"
              value={theme.color}
              onChange={(event) => change({ color: event.target.value })}
            />
            {t('mailTheme.otherColor')}
          </label>
        </div>
      </fieldset>

      <FormField
        label={t('mailTheme.name')}
        maxLength={60}
        value={theme.name}
        onChange={(event) => change({ name: event.target.value })}
      />

      <div className="grid gap-1.5">
        <p className="text-sm font-medium">{t('mailTheme.logo')}</p>
        <div className="flex flex-wrap items-center gap-3">
          {theme.logo && (
            <img src={theme.logo} alt="" className="h-10 max-w-40 rounded border bg-white object-contain p-1" />
          )}
          {/* The button of the browser speaks the language of the browser. */}
          <label className="border-input hover:bg-muted has-focus-visible:outline-2 flex h-10 cursor-pointer items-center rounded-lg border px-4 text-sm font-medium">
            <input
              type="file"
              accept="image/png,image/jpeg"
              aria-describedby={`${id}-logo-help`}
              className="sr-only"
              onChange={(event) => void handleLogo(event)}
            />
            {t(theme.logo ? 'mailTheme.changeLogo' : 'mailTheme.addLogo')}
          </label>
          {theme.logo && (
            <Button variant="ghost" size="sm" onClick={() => change({ logo: null })}>
              {t('mailTheme.removeLogo')}
            </Button>
          )}
        </div>
        <p
          id={`${id}-logo-help`}
          className={isLogoUnreadable ? 'text-destructive text-sm' : 'text-muted-foreground text-sm'}
        >
          {t(isLogoUnreadable ? 'mailTheme.logoFailed' : 'mailTheme.logoHelp')}
        </p>
      </div>

      {hasOtherTeams && (
        <label className="flex items-center gap-2">
          <input
            type="checkbox"
            className="accent-primary size-4"
            checked={everyTeam}
            onChange={(event) => setEveryTeam(event.target.checked)}
          />
          {t('mailTheme.everyTeam')}
        </label>
      )}

      {error && (
        <Alert variant="destructive">
          {errorMessage(error, t, 'mailTheme.nameInvalid')}
        </Alert>
      )}
      {(save.isSuccess || reset.isSuccess) && (
        <Alert variant="success" role="status">
          {t('mailTheme.saved')}
        </Alert>
      )}
      <div className="flex flex-wrap gap-2">
        <Button type="submit" loading={save.isPending}>
          {t('common.save')}
        </Button>
        {!isDefault && (
          <Button
            variant="ghost"
            loading={reset.isPending}
            onClick={() =>
              reset.mutate(undefined, { onSuccess: () => setTheme(DEFAULT_THEME) })
            }
          >
            {t('mailTheme.reset')}
          </Button>
        )}
      </div>

      <MailPreview theme={theme} teamId={teamId} />
    </form>
  );
}
