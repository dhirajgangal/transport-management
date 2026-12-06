import { useEffect } from 'react';
import { Modal, ScrollView, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppText } from '@/components/AppText';
import { Appear } from '@/components/Motion';
import { haptic } from '@/motion/haptics';
import { useTheme } from '@/theme/ThemeProvider';
import { elevation, radius, space } from '@/theme/tokens';

export function ConfirmationDialog({
  visible,
  title,
  body,
  rows,
  confirmLabel,
  cancelLabel,
  tone = 'primary',
  onConfirm,
  onCancel,
}: {
  visible: boolean;
  title: string;
  body?: string;
  /** What is about to be sent, one fact per row. */
  rows?: { label: string; value: string }[];
  /** Name the action ("Cancel trip"), not "OK". */
  confirmLabel?: string;
  cancelLabel?: string;
  tone?: 'primary' | 'danger';
  onConfirm: () => void;
  onCancel: () => void;
}) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  useEffect(() => {
    if (visible && tone === 'danger') {
      haptic('warning');
    }
  }, [tone, visible]);
  return (
    <Modal visible={visible} transparent animationType="fade" statusBarTranslucent navigationBarTranslucent onRequestClose={onCancel}>
      <View style={{ flex: 1, backgroundColor: colors.scrim, justifyContent: 'center', padding: space.xxl }}>
        <Appear style={{ maxHeight: '90%' }}>
        <View accessibilityViewIsModal style={{ maxHeight: '100%', backgroundColor: colors.card, borderRadius: radius.sheet, borderWidth: 1, borderColor: colors.line, boxShadow: elevation.sheet }}>
          <ScrollView contentContainerStyle={{ padding: space.xl, gap: space.md }}>
            <AppText variant="title" accessibilityRole="header">{title}</AppText>
            {body ? <AppText muted>{body}</AppText> : null}
            {rows?.map((row) => (
              <View key={row.label} style={{ flexDirection: 'row', justifyContent: 'space-between', gap: space.md }}>
                {/* A fixed share: a label sized to its text lost its last word in Devanagari on Android. */}
                <AppText muted style={{ width: '40%' }}>{row.label}</AppText>
                <AppText weight="semibold" tabular style={{ flex: 1, textAlign: 'right' }}>{row.value}</AppText>
              </View>
            ))}
            <AppButton label={confirmLabel ?? t('common.confirm')} variant={tone === 'danger' ? 'danger' : 'primary'} onPress={onConfirm} />
            <AppButton label={cancelLabel ?? t('common.cancel')} variant="secondary" onPress={onCancel} />
          </ScrollView>
        </View>
        </Appear>
      </View>
    </Modal>
  );
}
