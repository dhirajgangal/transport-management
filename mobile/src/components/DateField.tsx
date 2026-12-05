import { useState } from 'react';
import { Platform, Pressable, View } from 'react-native';
import DateTimePicker, { DateTimePickerAndroid } from '@react-native-community/datetimepicker';
import { useTranslation } from 'react-i18next';

import { AnimatedPressable } from '@/components/AnimatedPressable';
import { AppButton } from '@/components/AppButton';
import { AppText } from '@/components/AppText';
import { BottomSheet } from '@/components/BottomSheet';
import { Glyph } from '@/components/Glyph';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useTheme } from '@/theme/ThemeProvider';
import { layout, radius, space, touchTarget } from '@/theme/tokens';
import { parseDateValue, toDateValue } from '@/utils/dates';
import { formatBusinessDate } from '@/utils/money';

/** A calendar for an optional date. The value stays the `YYYY-MM-DD` string the API already takes. */
export function DateField({
  label,
  value,
  onChange,
  error,
  clearable = true,
}: {
  label: string;
  value: string;
  onChange: (value: string) => void;
  error?: string;
  /** Off where an emptied field would be left unchanged by the server. */
  clearable?: boolean;
}) {
  const { colors, scheme } = useTheme();
  const { t } = useTranslation();
  const locale = usePreferenceStore((state) => state.locale);
  const [open, setOpen] = useState(false);
  const [draft, setDraft] = useState(() => new Date());
  const current = parseDateValue(value);
  const text = current ? formatBusinessDate(value, locale) : value || t('common.chooseDate');
  const show = () => {
    const start = current ?? new Date();
    if (Platform.OS === 'android') {
      DateTimePickerAndroid.open({
        value: start,
        mode: 'date',
        onValueChange: (_event, date) => onChange(toDateValue(date)),
      });
      return;
    }
    setDraft(start);
    setOpen(true);
  };
  return (
    <View style={{ gap: 6 }}>
      <AppText variant="label">{label}</AppText>
      <View style={{ flexDirection: 'row', gap: space.sm }}>
        <AnimatedPressable
          scale="card"
          accessibilityLabel={`${label}: ${text}`}
          onPress={show}
          style={{ flex: 1, minHeight: layout.fieldHeight, flexDirection: 'row', alignItems: 'center', gap: space.sm, paddingHorizontal: space.md, borderRadius: radius.input, borderWidth: 1, borderColor: error ? colors.error : colors.line, backgroundColor: colors.background }}
        >
          <AppText muted={!value} style={{ flex: 1 }}>{text}</AppText>
          <Glyph name="calendar" size={18} color={colors.primaryText} />
        </AnimatedPressable>
        {value && clearable ? (
          <Pressable accessibilityRole="button" accessibilityLabel={`${t('common.clearChoice')}: ${label}`} onPress={() => onChange('')} style={{ minWidth: touchTarget, minHeight: touchTarget, alignItems: 'center', justifyContent: 'center' }}>
            <AppText variant="label" numberOfLines={1} style={{ color: colors.primaryText }}>{t('common.clear')}</AppText>
          </Pressable>
        ) : null}
      </View>
      {error ? <AppText variant="caption" style={{ color: colors.error }}>{error}</AppText> : null}
      {Platform.OS === 'ios' ? (
        <BottomSheet
          visible={open}
          title={label}
          onClose={() => setOpen(false)}
          footer={<AppButton label={t('common.done')} onPress={() => { onChange(toDateValue(draft)); setOpen(false); }} />}
        >
          <DateTimePicker value={draft} mode="date" display="inline" themeVariant={scheme} onValueChange={(_event, date) => setDraft(date)} />
        </BottomSheet>
      ) : null}
    </View>
  );
}
