import { useRef, useState } from 'react';
import { ActivityIndicator, View } from 'react-native';
import { Image } from 'expo-image';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppText } from '@/components/AppText';
import { captureReceiptPhoto, pickPrivateDocument, type PickedDocument } from '@/features/documents/privateFile';
import { useTheme } from '@/theme/ThemeProvider';
import { radius, space } from '@/theme/tokens';

/**
 * The receipt chosen for an entry, shown before it is sent so a wrong or unreadable one can be
 * replaced. Nothing is uploaded until the entry itself is saved.
 */
export function AttachmentField({ file, onChange, onBusyChange, cameraLabel, pickLabel }: {
  file: PickedDocument | null;
  onChange: (file: PickedDocument | null) => void;
  /** True while a photo or file is still being read, so a form can hold its Save button. */
  onBusyChange?: (busy: boolean) => void;
  /** Wording when the file is not a receipt. */
  cameraLabel?: string;
  pickLabel?: string;
}) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const [failed, setFailed] = useState<'' | 'masters.pickFailed' | 'camera.failed' | 'camera.denied'>('');
  const [busy, setBusy] = useState(false);
  const last = useRef<'pick' | 'capture'>('pick');
  const working = (value: boolean) => {
    setBusy(value);
    onBusyChange?.(value);
  };
  const pick = () => {
    last.current = 'pick';
    setFailed('');
    working(true);
    // Closing the picker without a choice keeps the file already chosen.
    void pickPrivateDocument().then((picked) => { if (picked) onChange(picked); }).catch(() => setFailed('masters.pickFailed')).finally(() => working(false));
  };
  const capture = () => {
    last.current = 'capture';
    setFailed('');
    working(true);
    void captureReceiptPhoto().then((taken) => {
      if (taken === 'denied') setFailed('camera.denied');
      else if (taken) onChange(taken);
    }).catch(() => setFailed('camera.failed')).finally(() => working(false));
  };
  const camera = <AppButton label={cameraLabel ?? t('camera.take')} icon="camera" variant="secondary" disabled={busy} onPress={capture} />;
  const problem = busy ? (
    <View accessibilityLiveRegion="polite" style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: space.sm }}>
      <ActivityIndicator size="small" color={colors.primaryText} />
      <AppText variant="caption" muted>{t('camera.preparing')}</AppText>
    </View>
  ) : failed ? (
    <View style={{ gap: space.xs }}>
      <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{t(failed)}</AppText>
      {/* A refused permission is not retried: the message says what to change. */}
      {failed === 'camera.denied' ? null : <AppButton label={t('common.retry')} variant="outline" onPress={() => (last.current === 'capture' ? capture() : pick())} />}
    </View>
  ) : null;
  if (!file) {
    return (
      <View style={{ gap: space.sm }}>
        {camera}
        <AppButton label={pickLabel ?? t('ops.photo')} icon="document" variant="secondary" disabled={busy} onPress={pick} />
        {problem}
      </View>
    );
  }
  return (
    <View style={{ gap: space.sm }}>
      {file.mimeType.startsWith('image/') ? (
        <Image source={{ uri: file.uri }} contentFit="contain" cachePolicy="none" accessibilityLabel={file.name} style={{ width: '100%', height: 220, borderRadius: radius.input, backgroundColor: colors.soft }} />
      ) : null}
      <AppText variant="caption" muted>{`${t('ops.photoPicked')}: ${file.name}`}</AppText>
      {camera}
      {problem}
      <AppButton label={t('ops.changePhoto')} icon="document" variant="secondary" disabled={busy} onPress={pick} />
      <AppButton label={t('ops.removePhoto')} variant="ghost" disabled={busy} onPress={() => onChange(null)} />
    </View>
  );
}
