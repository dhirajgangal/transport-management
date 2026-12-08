import type { Ref } from 'react';
import type { TextInputProps } from 'react-native';

import type { AppInputHandle } from '@/components/AppInput';
import { PasswordInput } from '@/components/PasswordInput';
import { PIN_LENGTH, pinDigits } from '@/features/auth/pin';

/**
 * The one place a PIN is typed: sign-in, registration, enable login, change and reset. It uses the
 * phone's own number keyboard, stays masked until "Show", and accepts digits only.
 */
export function PinInput({ onChangeText, ...props }: TextInputProps & {
  ref?: Ref<AppInputHandle>;
  label: string;
  error?: string;
  fill?: 'card' | 'soft';
  required?: boolean;
  onChangeText: (next: string) => void;
}) {
  return (
    <PasswordInput
      {...props}
      onChangeText={(next) => onChangeText(pinDigits(next))}
      keyboardType="number-pad"
      inputMode="numeric"
      maxLength={PIN_LENGTH}
      textContentType="oneTimeCode"
      autoComplete="off"
    />
  );
}
