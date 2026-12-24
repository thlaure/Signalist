const MIN_PASSWORD_LENGTH = 8;

/** Translation key of the first problem with a new password, or null when it is fine. */
export function newPasswordProblem(
  password: string,
  confirmation: string
): string | null {
  if (password.length < MIN_PASSWORD_LENGTH) return 'auth.passwordTooShort';
  if (password !== confirmation) return 'auth.passwordsMismatch';

  return null;
}
