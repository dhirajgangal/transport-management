import { View } from 'react-native';
import { Image } from 'expo-image';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppText } from '@/components/AppText';
import { pickPrivateDocument, type PickedDocument } from '@/features/documents/privateFile';
import { useTheme } from '@/theme/ThemeProvider';
import { radius, space } from '@/theme/tokens';

/**
 * The receipt chosen for an entry, shown before it is sent so a wrong or unreadable one can be
 * replaced. Nothing is uploaded until the entry itself is saved.
 */
export function AttachmentField({ file, onChange }: { file: PickedDocument | null; onChange: (file: PickedDocument | null) => void }) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const pick = () => {
    // Closing the picker without a choice keeps the file already chosen.
    void pickPrivateDocument().then((picked) => { if (picked) onChange(picked); });
  };
  if (!file) {
    return <AppButton label={t('ops.photo')} icon="document" variant="secondary" onPress={pick} />;
  }
  return (
    <View style={{ gap: space.sm }}>
      {file.mimeType.startsWith('image/') ? (
        <Image source={{ uri: file.uri }} contentFit="contain" cachePolicy="none" accessibilityLabel={file.name} style={{ width: '100%', height: 220, borderRadius: radius.input, backgroundColor: colors.soft }} />
      ) : null}
      <AppText variant="caption" muted>{`${t('ops.photoPicked')}: ${file.name}`}</AppText>
      <AppButton label={t('ops.changePhoto')} icon="document" variant="secondary" onPress={pick} />
      <AppButton label={t('ops.removePhoto')} variant="ghost" onPress={() => onChange(null)} />
    </View>
  );
}
