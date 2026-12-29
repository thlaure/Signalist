import { useState, type ComponentProps } from 'react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import FormField from './FormField';

type PasswordFieldProps = Omit<ComponentProps<typeof FormField>, 'type' | 'action'>;

/** People check what they typed by looking at it, not by typing it twice. */
export default function PasswordField(props: PasswordFieldProps) {
  const { t } = useTranslation();
  const [isVisible, setIsVisible] = useState(false);

  return (
    <FormField
      {...props}
      type={isVisible ? 'text' : 'password'}
      autoCapitalize="none"
      autoCorrect="off"
      spellCheck={false}
      action={
        <Button
          type="button"
          variant="outline"
          aria-label={t(isVisible ? 'auth.hidePassword' : 'auth.showPassword')}
          onClick={() => setIsVisible(!isVisible)}
        >
          {t(isVisible ? 'auth.hide' : 'auth.show')}
        </Button>
      }
    />
  );
}
