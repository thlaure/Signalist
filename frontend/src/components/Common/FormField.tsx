import { useId, type ComponentProps, type ReactNode } from 'react';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

interface FormFieldProps extends ComponentProps<'input'> {
  label: string;
  help?: string;
  /** Replaces the help. */
  error?: string | null;
  /** The button that goes with the field, on the same line. */
  action?: ReactNode;
}

/** A labelled text field, with its help or its error below. */
export default function FormField({
  label,
  help,
  error,
  action,
  ...input
}: FormFieldProps) {
  const id = useId();
  const note = error || help;

  return (
    <div className="grid gap-1.5">
      <Label htmlFor={id}>{label}</Label>
      <div className="flex gap-2">
        <Input
          id={id}
          aria-invalid={error ? true : undefined}
          aria-describedby={note ? `${id}-note` : undefined}
          {...input}
        />
        {action}
      </div>
      {note && (
        <p
          id={`${id}-note`}
          role={error ? 'alert' : undefined}
          className={error ? 'text-destructive text-sm' : 'text-muted-foreground text-sm'}
        >
          {note}
        </p>
      )}
    </div>
  );
}
