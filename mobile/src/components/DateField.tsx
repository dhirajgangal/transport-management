import { useState } from 'react';
import { Platform, View } from 'react-native';
import DateTimePicker, { DateTimePickerAndroid } from '@react-native-community/datetimepicker';
import { useTranslation } from 'react-i18next';

import { AnimatedPressable } from '@/components/AnimatedPressable';
import { AppButton } from '@/components/AppButton';
import { AppText } from '@/components/AppText';
import { FieldLabel, FieldMessage, fieldFrame, useFieldError } from '@/components/FieldParts';
import { BottomSheet } from '@/components/BottomSheet';
import { Glyph } from '@/components/Glyph';
import { useRevealError } from '@/components/revealError';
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
  required,
  disabled,
  clearable = true,
}: {
  label: string;
  value: string;
  onChange: (value: string) => void;
  error?: string;
  required?: boolean;
  disabled?: boolean;
  /** Off where an emptied field would be left unchanged by the server. */
  clearable?: boolean;
}) {
  const { colors, scheme } = useTheme();
  const { t } = useTranslation();
  const shownError = useFieldError(error, required, value);
  const fieldRef = useRevealError(shownError);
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
    <View ref={fieldRef} collapsable={false} style={{ gap: layout.labelGap }}>
      <FieldLabel label={label} required={required} />
      <View style={{ flexDirection: 'row', gap: space.sm }}>
        <AnimatedPressable
          scale="card"
          disabled={disabled}
          accessibilityRole="button"
          accessibilityLabel={`${label}: ${text}`}
          onPress={show}
          style={{ flex: 1, minHeight: layout.fieldHeight, flexDirection: 'row', alignItems: 'center', gap: space.sm, paddingHorizontal: space.md, borderRadius: radius.input, ...fieldFrame(colors, { error: shownError, disabled }) }}
        >
          <AppText muted={!value} style={{ flex: 1 }}>{text}</AppText>
          <Glyph name="calendar" size={18} color={colors.primaryText} />
        </AnimatedPressable>
        {value && clearable && !disabled ? (
          <AnimatedPressable accessibilityRole="button" accessibilityLabel={`${t('common.clearChoice')}: ${label}`} onPress={() => onChange('')} style={{ minWidth: touchTarget, minHeight: touchTarget, alignItems: 'center', justifyContent: 'center' }}>
            <AppText variant="label" numberOfLines={1} style={{ color: colors.primaryText }}>{t('common.clear')}</AppText>
          </AnimatedPressable>
        ) : null}
      </View>
      <FieldMessage error={shownError} />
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
