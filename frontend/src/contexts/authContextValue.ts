import { createContext } from 'react';
import type { LoginInput } from '../types';

export interface AuthContextValue {
  token: string | null;
  isAuthenticated: boolean;
  /** True when the server ended the session, not the user. */
  hasSessionExpired: boolean;
  login: (input: LoginInput) => Promise<void>;
  logout: () => void;
}

export const AuthContext = createContext<AuthContextValue | null>(null);
