import * as React from 'react';
import { cn } from 'cn';
import { Switch as SwitchPrimitive } from 'radix-ui';

function Switch({
  className,
  ...props
}: React.ComponentProps<typeof SwitchPrimitive.Root>) {
  return (
    <SwitchPrimitive.Root
      data-slot="switch"
      className={cn(
        'data-checked:bg-primary data-unchecked:bg-input relative inline-flex h-6 w-10 shrink-0 items-center rounded-full transition-colors disabled:opacity-50',
        // A finger needs more room than the switch itself.
        'after:absolute after:-inset-2.5',
        className
      )}
      {...props}
    >
      <SwitchPrimitive.Thumb className="bg-background pointer-events-none block size-5 rounded-full transition-transform data-checked:translate-x-4.5 data-unchecked:translate-x-0.5" />
    </SwitchPrimitive.Root>
  );
}

export { Switch };
