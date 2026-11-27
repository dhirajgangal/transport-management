import { useState } from 'react';
import { Pressable, View, type TextInputProps } from 'react-native';

import { useTranslation } from 'react-i18next';

import { AppInput } from '@/components/AppInput';
import { AppText } from '@/components/AppText';
import { useTheme } from '@/theme/ThemeProvider';

export function PasswordInput(props: TextInputProps & { label: string; error?: string; fill?: 'card' | 'soft' }) {
  const [visible, setVisible] = useState(false);
  const { colors } = useTheme();
  const { t } = useTranslation();
  return (
    <View>
      <AppInput {...props} secureTextEntry={!visible} />
      <Pressable
        accessibilityRole="button"
        accessibilityLabel={visible ? t('common.hide') : t('common.show')}
        onPress={() => setVisible((current) => !current)}
        style={{ position: 'absolute', right: 8, top: 36, minHeight: 48, justifyContent: 'center', paddingHorizontal: 8 }}
      >
        <AppText weight="semibold" style={{ color: colors.primary }}>
          {visible ? t('common.hide') : t('common.show')}
        </AppText>
      </Pressable>
    </View>
  );
}
