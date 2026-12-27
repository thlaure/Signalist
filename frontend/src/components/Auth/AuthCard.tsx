import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { setLocale } from '../../i18n';
import { toLocale } from '../../lib/locale';
import PageTitle from '../Common/PageTitle';

interface AuthCardProps {
  title: string;
  help?: ReactNode;
  children: ReactNode;
}

/** Frame shared by every page that works signed out. */
export default function AuthCard({ title, help, children }: AuthCardProps) {
  const { i18n } = useTranslation();
  const otherLocale = toLocale(i18n.language) === 'fr' ? 'en' : 'fr';

  return (
    <main className="mx-auto flex min-h-screen max-w-sm flex-col justify-center gap-6 px-4 py-8">
      <PageTitle title={title} />
      <p className="font-semibold">Signalist</p>
      <div className="space-y-1">
        <h1>{title}</h1>
        {help && <p className="text-muted-foreground">{help}</p>}
      </div>
      <div className="space-y-4">{children}</div>
      <Button
        variant="ghost"
        size="sm"
        className="-ml-3 self-start"
        lang={otherLocale}
        onClick={() => void setLocale(otherLocale)}
      >
        {otherLocale === 'fr' ? 'Français' : 'English'}
      </Button>
    </main>
  );
}
