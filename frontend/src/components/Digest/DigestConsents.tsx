import Alert from '@mui/material/Alert';
import FormControlLabel from '@mui/material/FormControlLabel';
import Stack from '@mui/material/Stack';
import Switch from '@mui/material/Switch';
import Typography from '@mui/material/Typography';
import { useTranslation } from 'react-i18next';
import type { ConsentPurpose, PrivacyProfile } from '../../api/privacy';
import type { usePrivacy } from '../../hooks/usePrivacy';
import { errorMessage } from '../../lib/errors';

interface ConsentSwitchesProps {
  purposes: ConsentPurpose[];
  profile: PrivacyProfile;
  change: ReturnType<typeof usePrivacy>['change'];
}

/** Each switch shows what the server has recorded: nothing is on until the user turns it on. */
export function ConsentSwitches({
  purposes,
  profile,
  change,
}: ConsentSwitchesProps) {
  const { t } = useTranslation();

  return (
    <Stack spacing={2}>
      {purposes.map((purpose) => (
        <div key={purpose}>
          <FormControlLabel
            label={t(`settings.${purpose}`)}
            control={
              <Switch
                checked={profile.consent[purpose]}
                disabled={change.isPending || profile.processingRestricted}
                onChange={(_, granted) =>
                  change.mutate({ type: 'consent', purpose, granted })
                }
                slotProps={{
                  input: {
                    role: 'switch',
                    'aria-describedby': `consent-${purpose}-help`,
                  },
                }}
              />
            }
          />
          <Typography
            id={`consent-${purpose}-help`}
            variant="body2"
            color="text.secondary"
          >
            {t(`settings.${purpose}Help`)}
          </Typography>
        </div>
      ))}
    </Stack>
  );
}

type DigestConsentsProps = Omit<ConsentSwitchesProps, 'purposes'>;

/** The two consents a digest needs. */
export default function DigestConsents({ profile, change }: DigestConsentsProps) {
  const { t } = useTranslation();

  return (
    <Stack spacing={2}>
      <ConsentSwitches
        purposes={['external_ai', 'newsletter']}
        profile={profile}
        change={change}
      />
      {change.isError && (
        <Alert severity="error">{errorMessage(change.error, t)}</Alert>
      )}
    </Stack>
  );
}
