import { useState } from 'react';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppInput } from '@/components/AppInput';
import { AppText } from '@/components/AppText';
import { FormError } from '@/components/FormError';
import { pinDigits } from '@/features/auth/pin';
import { space } from '@/theme/tokens';

/** The 6-digit code sent to an owner's email, to confirm the email or a new phone. */
export function EmailCodeStep({ hint, busy, error, onSubmit, onBack }: {
  hint: string;
  busy: boolean;
  error: string | null;
  onSubmit: (code: string) => void;
  onBack?: () => void;
}) {
  const { t } = useTranslation();
  const [code, setCode] = useState('');
  const [short, setShort] = useState(false);
  const submit = () => {
    if (code.length !== 6) {
      setShort(true);
      return;
    }
    onSubmit(code);
  };
  return (
    <AppCard style={{ gap: space.lg }}>
      <AppText variant="title" accessibilityRole="header">{t('account.verifyEmail')}</AppText>
      <AppText muted>{t('account.codeSent', { email: hint })}</AppText>
      <AppInput
        label={t('account.code')}
        fill="soft"
        value={code}
        onChangeText={(next) => { setCode(pinDigits(next)); setShort(false); }}
        keyboardType="number-pad"
        inputMode="numeric"
        textContentType="oneTimeCode"
        maxLength={6}
        autoFocus
        onSubmitEditing={submit}
        error={short ? t('account.codeSix') : undefined}
      />
      <FormError text={error} />
      <AppButton label={t('account.confirmCode')} loading={busy} onPress={submit} />
      {onBack ? <AppButton label={t('common.back')} variant="ghost" onPress={onBack} /> : null}
    </AppCard>
  );
}
