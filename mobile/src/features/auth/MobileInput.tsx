import type { TextInputProps } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AppInput } from '@/components/AppInput';
import { AppText } from '@/components/AppText';
import { space } from '@/theme/tokens';

/** The mobile number people sign in with, with India's country code in front. */
export function MobileInput(props: TextInputProps & { label?: string; error?: string; fill?: 'card' | 'soft'; required?: boolean }) {
  const { t } = useTranslation();
  return (
    <AppInput
      label={t('pin.mobile')}
      {...props}
      keyboardType="phone-pad"
      textContentType="telephoneNumber"
      autoComplete="tel"
      maxLength={15}
      prefix={<AppText weight="semibold" style={{ paddingLeft: space.md }}>+91</AppText>}
    />
  );
}
