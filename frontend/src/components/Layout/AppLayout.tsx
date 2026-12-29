import { Suspense } from 'react';
import { useTranslation } from 'react-i18next';
import { Outlet, useLocation } from 'react-router-dom';
import { useAccountLocale } from '../../hooks/useAccountLocale';
import LoadingSpinner from '../Common/LoadingSpinner';
import TextLink from '../Common/TextLink';
import Header from './Header';

export default function AppLayout() {
  const { t } = useTranslation();
  const { pathname } = useLocation();
  useAccountLocale();

  return (
    <div className="mx-auto max-w-3xl px-4 pb-16">
      <Header />
      <main className="pt-6">
        <Suspense fallback={<LoadingSpinner />}>
          <Outlet />
        </Suspense>
      </main>
      {pathname !== '/help' && (
        <footer className="mt-12 border-t pt-4 text-sm">
          <TextLink to="/help">{t('help.link')}</TextLink>
        </footer>
      )}
    </div>
  );
}
