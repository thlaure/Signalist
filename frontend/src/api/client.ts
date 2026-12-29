import axios, { AxiosError } from 'axios';
import type { ProblemDetails } from '../types';

const apiClient = axios.create({
  baseURL: '/api/v1',
  headers: {
    'Content-Type': 'application/json',
    Accept: 'application/json',
  },
});

const AUTH_TOKEN_KEY = 'auth_token';

type SessionListener = () => void;
const sessionListeners = new Set<SessionListener>();

/** Calls the listener when the server refuses the session. Returns the function to stop. */
export function onSessionExpired(listener: SessionListener): () => void {
  sessionListeners.add(listener);

  return () => {
    sessionListeners.delete(listener);
  };
}

// These pages work signed out: an expired token must not turn them into a 401.
const PUBLIC_PATHS = ['/auth/', '/unsubscribe', '/article-rating'];

function isPublicPath(url: string | undefined): boolean {
  return PUBLIC_PATHS.some((path) => url?.startsWith(path));
}

/** Retry-After is either a number of seconds or an HTTP date. */
function parseRetryAfter(header: unknown): number | null {
  if (typeof header !== 'string' || header === '') return null;

  const seconds = Number(header);
  if (!Number.isNaN(seconds)) return seconds;

  const date = Date.parse(header);

  return Number.isNaN(date) ? null : Math.max(0, (date - Date.now()) / 1000);
}

// Request interceptor to inject JWT token
apiClient.interceptors.request.use((config) => {
  const token = localStorage.getItem(AUTH_TOKEN_KEY);
  if (token && !isPublicPath(config.url)) {
    config.headers.Authorization = `Bearer ${token}`;
  }
  return config;
});

// Response interceptor for RFC 7807 error handling
apiClient.interceptors.response.use(
  (response) => response,
  (error: AxiosError<ProblemDetails>) => {
    // The session is over (except for pages that work signed out)
    if (error.response?.status === 401 && !isPublicPath(error.config?.url)) {
      localStorage.removeItem(AUTH_TOKEN_KEY);
      sessionListeners.forEach((listener) => listener());
    }

    if (error.response?.data?.type) {
      // RFC 7807 Problem Details response
      const problem = error.response.data;
      const enhancedError = new Error(problem.detail) as Error & {
        problem: ProblemDetails;
        retryAfter: number | null;
      };
      enhancedError.problem = problem;
      enhancedError.retryAfter = parseRetryAfter(
        error.response.headers['retry-after']
      );
      return Promise.reject(enhancedError);
    }
    return Promise.reject(error);
  }
);

export default apiClient;

// Helper to check if error is a ProblemDetails error
export function isProblemError(
  error: unknown
): error is Error & { problem: ProblemDetails } {
  return (
    error instanceof Error &&
    'problem' in error &&
    typeof (error as { problem?: unknown }).problem === 'object'
  );
}

export function isRateLimited(error: unknown): boolean {
  if (isProblemError(error)) return error.problem.status === 429;

  return axios.isAxiosError(error) && error.response?.status === 429;
}

/** Seconds to wait before trying again, when the server said so. */
export function getRetryAfter(error: unknown): number | null {
  if (axios.isAxiosError(error)) {
    return parseRetryAfter(error.response?.headers['retry-after']);
  }

  const hasRetryAfter =
    isProblemError(error) &&
    'retryAfter' in error &&
    typeof error.retryAfter === 'number';

  return hasRetryAfter ? (error.retryAfter as number) : null;
}
