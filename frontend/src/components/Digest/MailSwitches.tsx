import { useTranslation } from 'react-i18next';
import type { ConsentPurpose, PrivacyProfile } from '../../api/privacy';
import type { usePrivacy } from '../../hooks/usePrivacy';
import SwitchField from '../Common/SwitchField';

const PURPOSES: ConsentPurpose[] = ['external_ai', 'newsletter'];

interface MailSwitchesProps {
  profile: PrivacyProfile;
  change: ReturnType<typeof usePrivacy>['change'];
}

/** The two consents a digest needs. Nothing is on until the user turns it on. */
export default function MailSwitches({ profile, change }: MailSwitchesProps) {
  const { t } = useTranslation();

  return PURPOSES.map((purpose) => (
    <SwitchField
      key={purpose}
      label={t(`settings.${purpose}`)}
      help={t(`settings.${purpose}Help`)}
      checked={profile.consent[purpose]}
      disabled={change.isPending || profile.processingRestricted}
      onChange={(granted) => change.mutate({ type: 'consent', purpose, granted })}
    />
  ));
}
