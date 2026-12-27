import type { ComponentProps } from 'react';
import { cn } from 'cn';
import { LoaderCircleIcon } from 'lucide-react';

/** Decorative: always goes with words that say what is happening. */
function Spinner({ className, ...props }: ComponentProps<'svg'>) {
  return (
    <LoaderCircleIcon
      data-slot="spinner"
      aria-hidden
      className={cn('size-4 shrink-0 animate-spin', className)}
      {...props}
    />
  );
}

export { Spinner };
