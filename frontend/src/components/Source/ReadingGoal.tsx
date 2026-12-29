import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { useReadingGoal } from '../../hooks/useReadingGoal';
import { errorMessage } from '../../lib/errors';
import TextArea from '../Common/TextArea';

interface ReadingGoalProps {
  goal: string | null;
  /** Set for the goal of a team instead of the one of the user. */
  teamId?: string;
  canEdit?: boolean;
}

/** One sentence that helps the AI choose the articles. */
export default function ReadingGoal({ goal, teamId, canEdit = true }: ReadingGoalProps) {
  const { t } = useTranslation();
  const save = useReadingGoal(teamId);
  const title = t(teamId ? 'goal.team' : 'goal.own');

  if (!canEdit) {
    return (
      goal && (
        <section className="space-y-1">
          <h2>{title}</h2>
          <p>{goal}</p>
        </section>
      )
    );
  }

  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    const value = new FormData(event.currentTarget).get('goal');
    save.mutate(typeof value === 'string' ? value : '');
  };

  return (
    <form onSubmit={submit} className="space-y-3">
      <TextArea
        name="goal"
        label={title}
        help={t('goal.help')}
        defaultValue={goal ?? ''}
        placeholder={t('goal.example')}
        maxLength={300}
        rows={3}
        onChange={() => save.reset()}
      />
      <Button type="submit" variant="outline" loading={save.isPending}>
        {t('common.save')}
      </Button>
      <p role="status" className="text-muted-foreground text-sm">
        {save.isSuccess && t('goal.saved')}
      </p>
      {save.isError && <Alert variant="destructive">{errorMessage(save.error, t)}</Alert>}
    </form>
  );
}
