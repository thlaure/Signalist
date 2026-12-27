export interface LoginInput {
  email: string;
  password: string;
}

export interface LoginResponse {
  token: string;
  expiresIn: number;
}

export interface RegisterInput {
  email: string;
  password: string;
  locale?: 'en' | 'fr';
}

export interface RegisterResponse {
  id: string;
}

export interface VerifyEmailInput {
  userId: string;
  email: string;
  expiresAt: number;
  signature: string;
}

export interface VerifyEmailResponse {
  verified: boolean;
}

export interface ResendVerificationInput {
  email: string;
}

export interface ResendVerificationResponse {
  sent: boolean;
}

export interface ForgotPasswordInput {
  email: string;
}

export interface ResetPasswordInput {
  userId: string;
  expiresAt: number;
  signature: string;
  password: string;
}

export interface UnsubscribeInput {
  userId: string;
  signature: string;
}

// RFC 7807 Problem Details

export interface ProblemDetails {
  type: string;
  title: string;
  status: number;
  detail: string;
  instance?: string;
  errors?: Array<{
    field: string;
    message: string;
  }>;
}
