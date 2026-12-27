import { Suspense } from 'react';
import { Outlet } from 'react-router-dom';
import { useAccountLocale } from '../../hooks/useAccountLocale';
import LoadingSpinner from '../Common/LoadingSpinner';
import Header from './Header';

export default function AppLayout() {
  useAccountLocale();

  return (
    <div className="mx-auto max-w-3xl px-4 pb-16">
      <Header />
      <main className="pt-6">
        <Suspense fallback={<LoadingSpinner />}>
          <Outlet />
        </Suspense>
      </main>
    </div>
  );
}
