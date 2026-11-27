import { Modal, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppText } from '@/components/AppText';
import { useTheme } from '@/theme/ThemeProvider';
import { radius } from '@/theme/tokens';

export function ConfirmationDialog({
  visible,
  title,
  body,
  onConfirm,
  onCancel,
}: {
  visible: boolean;
  title: string;
  body: string;
  onConfirm: () => void;
  onCancel: () => void;
}) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  return (
    <Modal visible={visible} transparent animationType="fade" onRequestClose={onCancel}>
      <View style={{ flex: 1, backgroundColor: 'rgba(16,30,52,0.45)', justifyContent: 'center', padding: 24 }}>
        <View style={{ backgroundColor: colors.card, borderRadius: radius.card, padding: 20, gap: 16 }}>
          <AppText weight="bold" style={{ fontSize: 20 }}>
            {title}
          </AppText>
          <AppText muted>{body}</AppText>
          <AppButton label={t('common.confirm')} onPress={onConfirm} />
          <AppButton label={t('common.cancel')} variant="secondary" onPress={onCancel} />
        </View>
      </View>
    </Modal>
  );
}
