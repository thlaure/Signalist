import * as React from 'react';
import { cn } from 'cn';

function Textarea({ className, ...props }: React.ComponentProps<'textarea'>) {
  return (
    <textarea
      data-slot="textarea"
      className={cn(
        'border-input field-sizing-content max-h-32 min-h-10 w-full rounded-lg border bg-transparent px-3 py-2 text-base',
        className
      )}
      {...props}
    />
  );
}

export { Textarea };
