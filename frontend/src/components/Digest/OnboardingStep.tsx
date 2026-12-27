import type { ReactNode } from 'react';
import { CheckIcon } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { cn } from 'cn';
import { Badge } from '@/components/ui/badge';

export type StepState = 'todo' | 'waiting' | 'problem' | 'done' | 'locked';

const BADGES = {
  todo: { label: 'onboarding.stateTodo', variant: 'default' },
  waiting: { label: 'onboarding.stateWaiting', variant: 'secondary' },
  problem: { label: 'onboarding.stateProblem', variant: 'warning' },
  done: { label: 'onboarding.stateDone', variant: 'success' },
  locked: { label: 'onboarding.stateLocked', variant: 'secondary' },
} as const;

const NUMBER_COLORS: Record<StepState, string> = {
  todo: 'bg-primary text-primary-foreground',
  waiting: 'bg-primary text-primary-foreground',
  problem: 'bg-amber-100 text-amber-900',
  done: 'bg-emerald-100 text-emerald-800',
  locked: 'bg-muted text-muted-foreground',
};

interface OnboardingStepProps {
  number: number;
  title: string;
  help: string;
  state: StepState;
  children: ReactNode;
}

export default function OnboardingStep({
  number,
  title,
  help,
  state,
  children,
}: OnboardingStepProps) {
  const { t } = useTranslation();
  const { label, variant } = BADGES[state];

  return (
    <li className="space-y-4 rounded-xl border p-4 sm:p-6">
      <div className="flex items-start gap-3">
        <span
          aria-hidden
          className={cn(
            'grid size-7 shrink-0 place-items-center rounded-full text-sm font-semibold',
            NUMBER_COLORS[state]
          )}
        >
          {state === 'done' ? <CheckIcon className="size-4" /> : number}
        </span>
        <div className="min-w-0 grow">
          <h2>{title}</h2>
          <p className="text-muted-foreground text-sm">{help}</p>
        </div>
        <Badge variant={variant} className="mt-1">
          {t(label)}
        </Badge>
      </div>
      {children}
    </li>
  );
}
