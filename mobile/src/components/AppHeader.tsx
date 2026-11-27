import { View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { AppText } from '@/components/AppText';
import { BrandMark } from '@/components/BrandMark';
import { IconButton } from '@/components/IconButton';

export function AppHeader({ title, subtitle }: { title: string; subtitle?: string }) {
  const router = useRouter();
  const { t } = useTranslation();
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
      {router.canGoBack() ? (
        <IconButton label={t('common.back')} glyph="‹" onPress={() => router.back()} />
      ) : (
        <View style={{ width: 48 }} />
      )}
      <View style={{ flex: 1, gap: 2 }}>
        <AppText weight="bold" style={{ fontSize: 22 }}>
          {title}
        </AppText>
        {subtitle ? <AppText muted style={{ fontSize: 13 }}>{subtitle}</AppText> : null}
      </View>
      <BrandMark size={42} />
    </View>
  );
}
