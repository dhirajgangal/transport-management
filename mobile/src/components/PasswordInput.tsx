import { useState } from 'react';
import { Pressable, type TextInputProps } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AppInput } from '@/components/AppInput';
import { AppText } from '@/components/AppText';
import { useTheme } from '@/theme/ThemeProvider';
import { space, touchTarget } from '@/theme/tokens';

export function PasswordInput(props: TextInputProps & { label: string; error?: string; fill?: 'card' | 'soft' }) {
  const [visible, setVisible] = useState(false);
  const { colors } = useTheme();
  const { t } = useTranslation();
  return (
    <AppInput
      {...props}
      secureTextEntry={!visible}
      autoCapitalize="none"
      autoCorrect={false}
      suffix={
        <Pressable
          accessibilityRole="button"
          accessibilityLabel={visible ? t('common.hide') : t('common.show')}
          onPress={() => setVisible((current) => !current)}
          style={{ minHeight: touchTarget, minWidth: touchTarget, justifyContent: 'center', alignItems: 'center', paddingHorizontal: space.md }}
        >
          <AppText variant="label" numberOfLines={1} style={{ color: colors.primaryText }}>
            {visible ? t('common.hide') : t('common.show')}
          </AppText>
        </Pressable>
      }
    />
  );
}
