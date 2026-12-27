import { useTranslation } from 'react-i18next';
import { Spinner } from '@/components/ui/spinner';

interface LoadingSpinnerProps {
  message?: string;
}

export default function LoadingSpinner({ message }: LoadingSpinnerProps) {
  const { t } = useTranslation();
  const text = message ?? t('common.loading');

  return (
    <div
      role="progressbar"
      aria-label={text}
      className="text-muted-foreground flex min-h-40 items-center justify-center gap-3 text-sm"
    >
      <Spinner className="size-5" />
      {text}
    </div>
  );
}
