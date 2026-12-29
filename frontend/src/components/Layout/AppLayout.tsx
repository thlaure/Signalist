import { Suspense, useEffect, useRef } from 'react';
import { useTranslation } from 'react-i18next';
import { Outlet, useLocation, useNavigationType } from 'react-router-dom';
import { useAccountLocale } from '../../hooks/useAccountLocale';
import LoadingSpinner from '../Common/LoadingSpinner';
import TextLink from '../Common/TextLink';
import Header from './Header';

export default function AppLayout() {
  const { t } = useTranslation();
  const { pathname, hash } = useLocation();
  const navigationType = useNavigationType();
  const main = useRef<HTMLElement>(null);
  const lastPath = useRef(pathname);
  useAccountLocale();

  // A new page starts at its top, also for those who use the keyboard or a screen reader.
  useEffect(() => {
    if (lastPath.current === pathname) return;
    lastPath.current = pathname;
    if (main.current?.contains(document.activeElement)) return;
    // Going back, or to one part of a page: the browser or the page scrolls.
    main.current?.focus({ preventScroll: navigationType === 'POP' || hash !== '' });
  }, [pathname, hash, navigationType]);

  return (
    <div className="mx-auto max-w-3xl px-4 pb-16">
      <a
        href="#main"
        className="bg-background sr-only rounded-lg border focus:not-sr-only focus:absolute focus:top-2 focus:z-10 focus:px-4 focus:py-2"
      >
        {t('nav.skip')}
      </a>
      <Header />
      <main id="main" ref={main} tabIndex={-1} className="pt-6 outline-none">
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
