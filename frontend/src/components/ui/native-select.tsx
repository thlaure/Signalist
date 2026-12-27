import * as React from 'react';
import { cn } from 'cn';
import { ChevronDownIcon } from 'lucide-react';

function NativeSelect({ className, ...props }: React.ComponentProps<'select'>) {
  return (
    <div data-slot="native-select" className={cn('relative w-fit', className)}>
      <select
        className="border-input bg-background h-10 w-full appearance-none rounded-lg border pr-9 pl-3 text-base disabled:cursor-not-allowed disabled:opacity-60"
        {...props}
      />
      <ChevronDownIcon
        aria-hidden
        className="text-muted-foreground pointer-events-none absolute top-3 right-3 size-4"
      />
    </div>
  );
}

export { NativeSelect };
