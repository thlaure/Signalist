import { useId } from 'react';
import { useTranslation } from 'react-i18next';
import { Alert } from '@/components/ui/alert';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { useMailSchedule } from '../../hooks/useMailSchedule';
import { formatDateTime } from '../../lib/dates';
import { errorMessage } from '../../lib/errors';
import {
  DAYS,
  HOURS,
  dayName,
  deviceTimezone,
  hourName,
  inTimezone,
  type MailSchedule,
} from '../../lib/schedule';

interface MailScheduleFormProps {
  schedule: MailSchedule;
  teamId?: string;
  disabled?: boolean;
  /** Only for someone who gets the email. */
  showNext?: boolean;
}

export default function MailScheduleForm({
  schedule,
  teamId,
  disabled = false,
  showNext = true,
}: MailScheduleFormProps) {
  const { t, i18n } = useTranslation();
  const id = useId();
  const save = useMailSchedule(teamId);
  // Shown and saved with the clock of this device.
  const { day, hour, timezone } = save.isPending
    ? save.variables
    : inTimezone(schedule, deviceTimezone());
  const change = (choice: { day?: number; hour?: number }) =>
    save.mutate({ day, hour, timezone, ...choice });

  return (
    <div className="space-y-2">
      <div className="flex flex-wrap gap-4">
        <div className="grid gap-1.5">
          <Label htmlFor={`${id}-day`}>{t('schedule.day')}</Label>
          <NativeSelect
            id={`${id}-day`}
            value={day}
            disabled={disabled || save.isPending}
            onChange={({ target }) => change({ day: Number(target.value) })}
          >
            {DAYS.map((value) => (
              <option key={value} value={value}>
                {dayName(value, i18n.language)}
              </option>
            ))}
          </NativeSelect>
        </div>
        <div className="grid gap-1.5">
          <Label htmlFor={`${id}-hour`}>
            {t('schedule.hour')}
          </Label>
          <NativeSelect
            id={`${id}-hour`}
            value={hour}
            disabled={disabled || save.isPending}
            onChange={({ target }) => change({ hour: Number(target.value) })}
          >
            {HOURS.map((value) => (
              <option key={value} value={value}>
                {hourName(value, i18n.language)}
              </option>
            ))}
          </NativeSelect>
        </div>
      </div>
      {showNext && (
        <p role="status" className="text-muted-foreground text-sm">
          {t('digest.nextRun', { date: formatDateTime(schedule.nextRunAt, i18n.language) })}
        </p>
      )}
      {save.isError && <Alert variant="destructive">{errorMessage(save.error, t)}</Alert>}
    </div>
  );
}
