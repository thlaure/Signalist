import { useMutation, useQueryClient } from '@tanstack/react-query';
import { forgotPassword, resetPassword, unsubscribe } from '../api/auth';

export function useForgotPassword() {
  return useMutation({ mutationFn: forgotPassword });
}

export function useResetPassword() {
  return useMutation({ mutationFn: resetPassword });
}

export function useUnsubscribe() {
  const client = useQueryClient();

  return useMutation({
    mutationFn: unsubscribe,
    onSuccess: () => client.invalidateQueries({ queryKey: ['privacy'] }),
  });
}
