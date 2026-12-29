import { lazy, Suspense } from 'react';
import { Navigate, Routes, Route } from 'react-router-dom';
import ProtectedRoute from './components/Auth/ProtectedRoute';
import LoadingSpinner from './components/Common/LoadingSpinner';

const AppLayout = lazy(() => import('./components/Layout/AppLayout'));
const LoginPage = lazy(() => import('./pages/LoginPage'));
const RegisterPage = lazy(() => import('./pages/RegisterPage'));
const CheckEmailPage = lazy(() => import('./pages/CheckEmailPage'));
const VerifyEmailPage = lazy(() => import('./pages/VerifyEmailPage'));
const ForgotPasswordPage = lazy(() => import('./pages/ForgotPasswordPage'));
const ResetPasswordPage = lazy(() => import('./pages/ResetPasswordPage'));
const UnsubscribePage = lazy(() => import('./pages/UnsubscribePage'));
const SettingsPage = lazy(() => import('./pages/SettingsPage'));
const SourcesPage = lazy(() => import('./pages/SourcesPage'));
const DigestsPage = lazy(() => import('./pages/DigestsPage'));
const DigestPage = lazy(() => import('./pages/DigestPage'));
const TeamsPage = lazy(() => import('./pages/TeamsPage'));
const TeamPage = lazy(() => import('./pages/TeamPage'));
const TeamSourcesPage = lazy(() => import('./pages/TeamSourcesPage'));
const TeamMembersPage = lazy(() => import('./pages/TeamMembersPage'));
const MailThemePage = lazy(() => import('./pages/MailThemePage'));
const TeamMailThemePage = lazy(() =>
  import('./pages/MailThemePage').then((page) => ({ default: page.TeamMailThemePage }))
);
const RatePage = lazy(() => import('./pages/RatePage'));
const HelpPage = lazy(() => import('./pages/HelpPage'));
const InvitationPage = lazy(() => import('./pages/InvitationPage'));

export default function App() {
  return (
    <Suspense fallback={<LoadingSpinner />}>
      <Routes>
        <Route path="/login" element={<LoginPage />} />
        <Route path="/register" element={<RegisterPage />} />
        <Route path="/check-email" element={<CheckEmailPage />} />
        <Route path="/verify-email" element={<VerifyEmailPage />} />
        <Route path="/forgot-password" element={<ForgotPasswordPage />} />
        <Route path="/reset-password" element={<ResetPasswordPage />} />
        <Route path="/unsubscribe" element={<UnsubscribePage />} />
        <Route path="/rate" element={<RatePage />} />
        <Route element={<ProtectedRoute />}>
          <Route element={<AppLayout />}>
            <Route path="/" element={<Navigate to="/digests" replace />} />
            <Route path="/sources" element={<SourcesPage />} />
            <Route path="/digests" element={<DigestsPage />} />
            <Route path="/digests/:id" element={<DigestPage />} />
            <Route path="/teams" element={<TeamsPage />} />
            <Route path="/teams/:id" element={<TeamPage />} />
            <Route path="/teams/:id/sources" element={<TeamSourcesPage />} />
            <Route path="/teams/:id/members" element={<TeamMembersPage />} />
            <Route path="/teams/:id/mail-theme" element={<TeamMailThemePage />} />
            <Route path="/invitations" element={<InvitationPage />} />
            {/* The payment page sends people back here. */}
            <Route path="/billing" element={<Navigate to="/settings#plan" replace />} />
            <Route path="/settings" element={<SettingsPage />} />
            <Route path="/settings/mail-theme" element={<MailThemePage />} />
            <Route path="/help" element={<HelpPage />} />
            <Route path="*" element={<Navigate to="/digests" replace />} />
          </Route>
        </Route>
      </Routes>
    </Suspense>
  );
}
