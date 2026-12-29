import { useMutation } from '@tanstack/react-query';
import apiClient from '../api/client';

export interface MailRating {
  digest: string;
  article: number;
  isUseful: boolean;
  signature: string;
}

/** An opinion given from an email, without signing in. */
export function useMailRating() {
  return useMutation({
    mutationFn: async (rating: MailRating) => apiClient.post('/article-rating', rating),
  });
}
