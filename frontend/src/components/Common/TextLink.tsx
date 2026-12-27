import { Link, type LinkProps } from 'react-router-dom';
import { cn } from 'cn';

/** A link to another page of the app, inside or next to a text. */
export default function TextLink({ className, ...props }: LinkProps) {
  return (
    <Link
      className={cn('text-primary underline underline-offset-4', className)}
      {...props}
    />
  );
}
