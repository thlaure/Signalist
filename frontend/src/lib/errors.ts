import type { TFunction } from 'i18next';
import { getRetryAfter, isProblemError, isRateLimited } from '../api/client';

const MESSAGES_BY_PROBLEM: Record<string, string> = {
  'invalid-credentials': 'errors.invalidCredentials',
  'email-not-verified': 'errors.emailNotVerified',
  'invalid-verification-token': 'errors.invalidVerificationLink',
  'invalid-reset-link': 'errors.invalidResetLink',
  'feed-url-already-exists': 'errors.sourceAlreadyAdded',
  'plan-limit-reached': 'errors.sourceLimitReached',
  'processing-restricted': 'errors.processingPaused',
  'consent-required': 'errors.consentRequired',
  'last-administrator': 'errors.lastAdministrator',
  'already-member': 'errors.alreadyMember',
  'active-subscription': 'errors.activeSubscription',
};

export function problemSlug(error: unknown): string | null {
  return isProblemError(error)
    ? (error.problem.type.split('/').pop() ?? null)
    : null;
}

/** Which fields of a form the server refused. */
export function refusedFields(error: unknown): string[] {
  return isProblemError(error)
    ? (error.problem.errors ?? []).map(({ field }) => field)
    : [];
}

/**
 * Server details are written in English for developers, so they are never shown:
 * known problems have a translation, other refusals get the fallback.
 */
export function errorMessage(
  error: unknown,
  t: TFunction,
  fallbackKey = 'errors.generic'
): string {
  if (isRateLimited(error)) {
    const seconds = getRetryAfter(error);

    return seconds === null
      ? t('errors.rateLimited')
      : t('errors.rateLimitedMinutes', {
          count: Math.max(1, Math.ceil(seconds / 60)),
        });
  }

  const key = MESSAGES_BY_PROBLEM[problemSlug(error) ?? ''];
  if (key) return t(key);

  const isRefusal = isProblemError(error) && error.problem.status < 500;

  return t(isRefusal ? fallbackKey : 'errors.generic');
}
