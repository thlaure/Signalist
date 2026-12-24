import type { ReactNode } from 'react';
import Avatar from '@mui/material/Avatar';
import Chip from '@mui/material/Chip';
import Paper from '@mui/material/Paper';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import CheckIcon from '@mui/icons-material/Check';
import { useTranslation } from 'react-i18next';

export type StepState = 'todo' | 'waiting' | 'problem' | 'done' | 'locked';

const CHIPS = {
  todo: { label: 'onboarding.stateTodo', color: 'primary' },
  waiting: { label: 'onboarding.stateWaiting', color: 'info' },
  problem: { label: 'onboarding.stateProblem', color: 'warning' },
  done: { label: 'onboarding.stateDone', color: 'success' },
  locked: { label: 'onboarding.stateLocked', color: 'default' },
} as const;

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
  const chip = CHIPS[state];
  const avatarColors: Record<StepState, string> = {
    todo: 'primary.main',
    waiting: 'primary.main',
    problem: 'warning.dark',
    done: 'success.main',
    locked: 'secondary.main',
  };

  return (
    <Paper component="li" variant="outlined" sx={{ p: { xs: 2, sm: 3 } }}>
      <Stack direction="row" spacing={2} alignItems="flex-start" mb={1}>
        <Avatar
          aria-hidden
          sx={{
            width: 32,
            height: 32,
            fontSize: '1rem',
            bgcolor: avatarColors[state],
          }}
        >
          {state === 'done' ? <CheckIcon fontSize="small" /> : number}
        </Avatar>
        <Typography variant="h6" component="h2" sx={{ flexGrow: 1, pt: 0.5 }}>
          {title}
        </Typography>
        <Chip size="small" color={chip.color} label={t(chip.label)} />
      </Stack>
      <Typography color="text.secondary" mb={2}>
        {help}
      </Typography>
      {children}
    </Paper>
  );
}
