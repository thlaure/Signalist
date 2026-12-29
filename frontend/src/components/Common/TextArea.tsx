import { useId, type ComponentProps } from 'react';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

interface TextAreaProps extends ComponentProps<'textarea'> {
  label: string;
  help?: string;
}

/** A labelled text of several lines, with its help below. */
export default function TextArea({ label, help, ...textarea }: TextAreaProps) {
  const id = useId();

  return (
    <div className="grid gap-1.5">
      <Label htmlFor={id}>{label}</Label>
      <Textarea
        id={id}
        className="max-h-80 min-h-24"
        aria-describedby={help ? `${id}-help` : undefined}
        {...textarea}
      />
      {help && (
        <p id={`${id}-help`} className="text-muted-foreground text-sm">
          {help}
        </p>
      )}
    </div>
  );
}
