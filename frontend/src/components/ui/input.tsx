import * as React from 'react';
import { cn } from 'cn';

function Input({ className, ...props }: React.ComponentProps<'input'>) {
  return (
    <input
      data-slot="input"
      className={cn(
        'border-input placeholder:text-muted-foreground disabled:bg-muted aria-invalid:border-destructive h-10 w-full min-w-0 rounded-lg border bg-transparent px-3 text-base disabled:cursor-not-allowed disabled:opacity-60',
        className
      )}
      {...props}
    />
  );
}

export { Input };
