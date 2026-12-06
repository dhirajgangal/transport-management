import { useEffect } from 'react';
import { ActivityIndicator, Modal, ScrollView, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppText } from '@/components/AppText';
import { Glyph, type GlyphName } from '@/components/Glyph';
import { Appear } from '@/components/Motion';
import { haptic } from '@/motion/haptics';
import { useTheme } from '@/theme/ThemeProvider';
import { elevation, radius, space } from '@/theme/tokens';

export type DialogTone = 'primary' | 'danger' | 'warning' | 'info' | 'success' | 'error';

const toneLook: Record<DialogTone, { icon: GlyphName; color: 'primaryText' | 'error' | 'warning' | 'success' }> = {
  primary: { icon: 'info', color: 'primaryText' },
  info: { icon: 'info', color: 'primaryText' },
  success: { icon: 'check', color: 'success' },
  warning: { icon: 'warning', color: 'warning' },
  danger: { icon: 'warning', color: 'error' },
  error: { icon: 'close', color: 'error' },
};

function ToneHeader({ tone, title }: { tone: DialogTone; title: string }) {
  const { colors } = useTheme();
  const { icon, color } = toneLook[tone];
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: space.md }}>
      <View style={{ width: 40, height: 40, borderRadius: 20, alignItems: 'center', justifyContent: 'center', borderWidth: 1, borderColor: colors[color], backgroundColor: colors.background }}>
        <Glyph name={icon} color={colors[color]} />
      </View>
      <AppText variant="title" accessibilityRole="header" style={{ flex: 1 }}>{title}</AppText>
    </View>
  );
}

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
  /** danger: destructive. warning and info change the icon and colour only. */
  tone?: DialogTone;
  onConfirm: () => void;
  onCancel: () => void;
}) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  useEffect(() => {
    if (visible && (tone === 'danger' || tone === 'warning')) {
      haptic('warning');
    }
  }, [tone, visible]);
  return (
    <Modal visible={visible} transparent animationType="fade" statusBarTranslucent navigationBarTranslucent onRequestClose={onCancel}>
      <View style={{ flex: 1, backgroundColor: colors.scrim, justifyContent: 'center', padding: space.xxl }}>
        <Appear style={{ maxHeight: '90%' }}>
        <View accessibilityViewIsModal style={{ maxHeight: '100%', backgroundColor: colors.card, borderRadius: radius.sheet, borderWidth: 1, borderColor: colors.line, boxShadow: elevation.sheet }}>
          <ScrollView contentContainerStyle={{ padding: space.xl, gap: space.md }}>
            <ToneHeader tone={tone} title={title} />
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

/** One-button notice for a result the person must read: an error with detail, a warning, a refusal. */
export function NoticeDialog({
  visible,
  title,
  body,
  tone = 'info',
  buttonLabel,
  onClose,
}: {
  visible: boolean;
  title?: string;
  body: string;
  tone?: 'info' | 'warning' | 'error' | 'success';
  buttonLabel?: string;
  onClose: () => void;
}) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const fallback = tone === 'error' ? t('common.errorTitle') : tone === 'warning' ? t('common.warningTitle') : tone === 'success' ? t('common.saved') : t('common.infoTitle');
  return (
    <Modal visible={visible} transparent animationType="fade" statusBarTranslucent navigationBarTranslucent onRequestClose={onClose}>
      <View style={{ flex: 1, backgroundColor: colors.scrim, justifyContent: 'center', padding: space.xxl }}>
        <Appear style={{ maxHeight: '90%' }}>
          <View accessibilityViewIsModal accessibilityLiveRegion="assertive" style={{ maxHeight: '100%', backgroundColor: colors.card, borderRadius: radius.sheet, borderWidth: 1, borderColor: colors.line, boxShadow: elevation.sheet }}>
            <ScrollView contentContainerStyle={{ padding: space.xl, gap: space.md }}>
              <ToneHeader tone={tone} title={title ?? fallback} />
              <AppText muted>{body}</AppText>
              <AppButton label={buttonLabel ?? t('common.ok')} onPress={onClose} />
            </ScrollView>
          </View>
        </Appear>
      </View>
    </Modal>
  );
}

/**
 * Blocks the screen while a money or account action is in flight. It has no button and Android Back
 * does nothing, so nothing can be sent twice or abandoned half way.
 */
export function ProcessingDialog({ visible, label }: { visible: boolean; label?: string }) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  return (
    <Modal visible={visible} transparent animationType="fade" statusBarTranslucent navigationBarTranslucent onRequestClose={() => undefined}>
      <View style={{ flex: 1, backgroundColor: colors.scrim, justifyContent: 'center', padding: space.xxl }}>
        <View accessibilityViewIsModal accessibilityLiveRegion="polite" style={{ flexDirection: 'row', alignItems: 'center', gap: space.lg, padding: space.xl, backgroundColor: colors.card, borderRadius: radius.sheet, borderWidth: 1, borderColor: colors.line, boxShadow: elevation.sheet }}>
          <ActivityIndicator color={colors.primaryText} size="large" />
          <AppText weight="semibold" style={{ flex: 1 }}>{label ?? t('common.working')}</AppText>
        </View>
      </View>
    </Modal>
  );
}
