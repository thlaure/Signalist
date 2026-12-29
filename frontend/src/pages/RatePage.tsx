import { useEffect } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useSearchParams } from 'react-router-dom';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { isProblemError } from '../api/client';
import AuthCard from '../components/Auth/AuthCard';
import LoadingSpinner from '../components/Common/LoadingSpinner';
import { useMailRating, type MailRating } from '../hooks/useMailRating';
import { errorMessage } from '../lib/errors';

function readRating(params: URLSearchParams): MailRating | null {
  const digest = params.get('digest');
  const article = params.get('article');
  const signature = params.get('signature');

  return digest && article && signature
    ? { digest, article: Number(article), isUseful: params.get('useful') === '1', signature }
    : null;
}

/** The answer is already in the link: opening the page saves it. */
export default function RatePage() {
  const { t } = useTranslation();
  const [params] = useSearchParams();
  const { mutate, data, error, isError, isPending, variables } = useMailRating();
  const rating = readRating(params);
  const isRefused = !rating || (isProblemError(error) && error.problem.status < 500);

  useEffect(() => {
    const answer = readRating(params);
    if (answer) mutate(answer);
  }, [params, mutate]);

  if (isRefused) {
    return (
      <AuthCard title={t('rating.title')}>
        <Alert variant="destructive">{t('rating.invalid')}</Alert>
        <Button asChild className="w-full">
          <Link to="/digests">{t('digest.title')}</Link>
        </Button>
      </AuthCard>
    );
  }

  const answer = variables?.isUseful ?? rating.isUseful;

  return (
    <AuthCard title={t('rating.title')}>
      {isPending && <LoadingSpinner />}
      {isError && (
        <>
          <Alert variant="destructive">{errorMessage(error, t)}</Alert>
          <Button className="w-full" onClick={() => mutate({ ...rating, isUseful: answer })}>
            {t('rating.retry')}
          </Button>
        </>
      )}
      {data && (
        <>
          <Alert variant="success" role="status">
            {t(answer ? 'rating.savedUseful' : 'rating.savedUseless')}
          </Alert>
          <Button
            variant="outline"
            className="w-full"
            onClick={() => mutate({ ...rating, isUseful: !answer })}
          >
            {t(answer ? 'rating.changeToUseless' : 'rating.changeToUseful')}
          </Button>
        </>
      )}
    </AuthCard>
  );
}
