import { useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import AgentKeys from '../components/Agent/AgentKeys';
import FormField from '../components/Common/FormField';
import PasswordField from '../components/Common/PasswordField';
import LoadingSpinner from '../components/Common/LoadingSpinner';
import PageTitle from '../components/Common/PageTitle';
import SwitchField from '../components/Common/SwitchField';
import MailScheduleForm from '../components/Digest/MailScheduleForm';
import MailSwitches from '../components/Digest/MailSwitches';
import PlanSection from '../components/Settings/PlanSection';
import { usePrivacy } from '../hooks/usePrivacy';
import { isProblemError } from '../api/client';
import { useAuth } from '../hooks/useAuth';
import { errorMessage } from '../lib/errors';
import type { Locale } from '../lib/locale';
import { dropScreenStates } from '../lib/screen';

export default function SettingsPage() {
  const { t } = useTranslation();
  const { logout } = useAuth();
  const { profile, change, remove, download } = usePrivacy();
  const [password, setPassword] = useState('');
  const [confirmDelete, setConfirmDelete] = useState(false);
  const data = profile.data;
  const error = profile.error || change.error || download.error;

  const isPasswordWrong = isProblemError(remove.error) && remove.error.problem.status === 403;

  const exportData = async () => {
    const result = await download.mutateAsync();
    const url = URL.createObjectURL(new Blob([JSON.stringify(result, null, 2)], { type: 'application/json' }));
    const anchor = document.createElement('a');
    anchor.href = url;
    anchor.download = 'signalist-export.json';
    anchor.click();
    URL.revokeObjectURL(url);
  };

  const saveName = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    const value = new FormData(event.currentTarget).get('displayName');
    change.mutate({
      type: 'profile',
      displayName: typeof value === 'string' ? value : '',
    });
  };

  const cancelDelete = () => {
    remove.reset();
    setConfirmDelete(false);
    setPassword('');
  };

  return (
    <div className="space-y-6">
      <PageTitle title={t('settings.title')} />
      <h1>{t('settings.title')}</h1>
      {error && (
        <Alert variant="destructive">
          {errorMessage(error, t, 'settings.failed')}
        </Alert>
      )}
      {profile.isPending && <LoadingSpinner />}
      {data && (
        <div className="divide-y *:py-8 *:first:pt-0">
          <section className="space-y-4">
            <div>
              <h2>{t('settings.account')}</h2>
              <p className="text-muted-foreground text-sm">{data.email}</p>
            </div>
            <form key={data.displayName} onSubmit={saveName}>
              <FormField
                name="displayName"
                label={t('settings.displayName')}
                defaultValue={data.displayName}
                autoComplete="name"
                maxLength={100}
                action={
                  <Button type="submit" variant="outline" disabled={change.isPending}>
                    {t('common.save')}
                  </Button>
                }
              />
            </form>
            <div className="grid gap-1.5">
              <Label htmlFor="settings-language">{t('settings.language')}</Label>
              <NativeSelect
                id="settings-language"
                value={data.locale}
                disabled={change.isPending}
                onChange={(event) =>
                  change.mutate({
                    type: 'profile',
                    displayName: data.displayName,
                    locale: event.target.value as Locale,
                  })
                }
              >
                <option value="en" lang="en">
                  English
                </option>
                <option value="fr" lang="fr">
                  Français
                </option>
              </NativeSelect>
            </div>
          </section>

          <section className="space-y-4">
            <h2>{t('settings.mail')}</h2>
            {data.processingRestricted && (
              <p className="text-muted-foreground text-sm">{t('settings.pausedHelp')}</p>
            )}
            <MailSwitches profile={data} change={change} />
            <MailScheduleForm
              schedule={data.schedule}
              disabled={data.processingRestricted}
              showNext={data.mail === 'on'}
            />
            <Button asChild variant="outline">
              <Link to="/settings/mail-theme">{t('mailTheme.change')}</Link>
            </Button>
          </section>

          <PlanSection />
          <AgentKeys />

          <section className="space-y-4">
            <h2>{t('settings.data')}</h2>
            <SwitchField
              label={t('settings.restrict')}
              help={t('settings.restrictHelp')}
              checked={data.processingRestricted}
              disabled={change.isPending}
              onChange={(restricted) => change.mutate({ type: 'restrict', restricted })}
            />
            <div className="flex flex-wrap gap-2">
              <Button
                variant="outline"
                loading={download.isPending}
                onClick={() => void exportData().catch(() => undefined)}
              >
                {t('settings.export')}
              </Button>
              {!confirmDelete && (
                <Button variant="outline" onClick={() => setConfirmDelete(true)}>
                  {t('settings.deleteTitle')}
                </Button>
              )}
            </div>
            {confirmDelete && (
              <div className="border-destructive space-y-4 rounded-xl border p-4">
                <p>{t('settings.deleteHelp')}</p>
                <PasswordField
                  label={t('settings.password')}
                  autoComplete="current-password"
                  autoFocus
                  value={password}
                  error={isPasswordWrong ? t('settings.wrongPassword') : null}
                  onChange={(event) => {
                    setPassword(event.target.value);
                    remove.reset();
                  }}
                />
                {remove.error && !isPasswordWrong && (
                  <Alert variant="destructive">
                    {errorMessage(remove.error, t, 'settings.deleteFailed')}
                  </Alert>
                )}
                <div className="flex flex-wrap gap-2">
                  <Button
                    variant="destructive"
                    disabled={!password}
                    loading={remove.isPending}
                    onClick={() =>
                      remove.mutate(password, {
                        onSuccess: () => {
                          dropScreenStates(data.id);
                          logout();
                        },
                      })
                    }
                  >
                    {t('settings.confirmDelete')}
                  </Button>
                  <Button variant="ghost" onClick={cancelDelete}>
                    {t('common.cancel')}
                  </Button>
                </div>
              </div>
            )}
          </section>
        </div>
      )}
      {/* Also when the profile cannot load. */}
      <Button variant="outline" onClick={logout}>
        {t('nav.logout')}
      </Button>
    </div>
  );
}
