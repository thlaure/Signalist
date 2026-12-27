import { useId } from 'react';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';

interface SwitchFieldProps {
  label: string;
  help: string;
  checked: boolean;
  disabled: boolean;
  onChange: (checked: boolean) => void;
}

/** A setting that is saved as soon as it is switched. */
export default function SwitchField({
  label,
  help,
  checked,
  disabled,
  onChange,
}: SwitchFieldProps) {
  const id = useId();

  return (
    <div className="flex items-start justify-between gap-4">
      <div>
        <Label htmlFor={id} className="text-base">
          {label}
        </Label>
        <p id={`${id}-help`} className="text-muted-foreground text-sm">
          {help}
        </p>
      </div>
      <Switch
        id={id}
        checked={checked}
        disabled={disabled}
        onCheckedChange={onChange}
        aria-describedby={`${id}-help`}
      />
    </div>
  );
}
