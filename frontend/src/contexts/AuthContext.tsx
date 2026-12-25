import {
  useState,
  useCallback,
  useEffect,
  useMemo,
  type ReactNode,
} from 'react';
import { useNavigate } from 'react-router-dom';
import { login as loginApi } from '../api/auth';
import { onSessionExpired } from '../api/client';
import type { LoginInput } from '../types';
import { AuthContext } from './authContextValue';
import { useQueryClient } from '@tanstack/react-query';

const AUTH_TOKEN_KEY = 'auth_token';

export function AuthProvider({ children }: { children: ReactNode }) {
  const [token, setToken] = useState<string | null>(() =>
    localStorage.getItem(AUTH_TOKEN_KEY)
  );
  const [hasSessionExpired, setHasSessionExpired] = useState(false);
  const navigate = useNavigate();
  const queryClient = useQueryClient();

  // ProtectedRoute then opens the sign-in page and remembers the requested address.
  useEffect(
    () =>
      onSessionExpired(() => {
        queryClient.clear();
        setHasSessionExpired(true);
        setToken(null);
      }),
    [queryClient]
  );

  const login = useCallback(
    async (input: LoginInput) => {
      const response = await loginApi(input);
      queryClient.clear();
      localStorage.setItem(AUTH_TOKEN_KEY, response.token);
      setHasSessionExpired(false);
      setToken(response.token);
    },
    [queryClient]
  );

  const logout = useCallback(() => {
    queryClient.clear();
    localStorage.removeItem(AUTH_TOKEN_KEY);
    setHasSessionExpired(false);
    setToken(null);
    navigate('/login');
  }, [navigate, queryClient]);

  const value = useMemo(
    () => ({
      token,
      isAuthenticated: token !== null,
      hasSessionExpired,
      login,
      logout,
    }),
    [token, hasSessionExpired, login, logout]
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}
