import apiClient from './client';
import type {
  ForgotPasswordInput,
  LoginInput,
  LoginResponse,
  RegisterInput,
  RegisterResponse,
  ResendVerificationInput,
  ResendVerificationResponse,
  ResetPasswordInput,
  UnsubscribeInput,
  VerifyEmailInput,
  VerifyEmailResponse,
} from '../types';

export async function login(input: LoginInput): Promise<LoginResponse> {
  const response = await apiClient.post<LoginResponse>('/auth/login', input);
  return response.data;
}

export async function register(
  input: RegisterInput
): Promise<RegisterResponse> {
  const response = await apiClient.post<RegisterResponse>(
    '/auth/register',
    input
  );
  return response.data;
}

export async function verifyEmail(
  input: VerifyEmailInput
): Promise<VerifyEmailResponse> {
  const response = await apiClient.post<VerifyEmailResponse>(
    '/auth/verify-email',
    input
  );
  return response.data;
}

export async function resendVerification(
  input: ResendVerificationInput
): Promise<ResendVerificationResponse> {
  const response = await apiClient.post<ResendVerificationResponse>(
    '/auth/resend-verification',
    input
  );
  return response.data;
}

export async function forgotPassword(input: ForgotPasswordInput): Promise<void> {
  await apiClient.post('/auth/forgot-password', input);
}

export async function resetPassword(input: ResetPasswordInput): Promise<void> {
  await apiClient.post('/auth/reset-password', input);
}

export async function unsubscribe(input: UnsubscribeInput): Promise<void> {
  await apiClient.post('/unsubscribe', undefined, { params: input });
}
