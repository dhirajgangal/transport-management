import { useState } from 'react';
import { View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AnimatedPressable } from '@/components/AnimatedPressable';
import { AppInput } from '@/components/AppInput';
import { AppText } from '@/components/AppText';
import { FieldLabel, FieldMessage, fieldFrame, useFieldError } from '@/components/FieldParts';
import { BottomSheet } from '@/components/BottomSheet';
import { Glyph } from '@/components/Glyph';
import { ListGroup, ListItem } from '@/components/ListItem';
import { haptic } from '@/motion/haptics';
import { useRevealError } from '@/components/revealError';
import { useTheme } from '@/theme/ThemeProvider';
import { layout, radius, space } from '@/theme/tokens';

export type SelectOption = { id: string; label: string };

const SEARCH_FROM = 8;

/** Chooses one of many records in a searchable sheet. The value is the same id the API receives. */
export function SelectInput({
  label,
  value,
  options,
  onChange,
  error,
  required,
  disabled,
  clearable = true,
  emptyText,
  searchable = false,
}: {
  label: string;
  value: string;
  options: SelectOption[];
  onChange: (id: string) => void;
  error?: string;
  required?: boolean;
  disabled?: boolean;
  clearable?: boolean;
  /** Explains why there is nothing to choose. */
  emptyText?: string;
  /** Record pickers always search, however few records are loaded. */
  searchable?: boolean;
}) {
  const { colors } = useTheme();
  const { t } = useTranslation();
  const shownError = useFieldError(error, required, value);
  const fieldRef = useRevealError(shownError);
  const [open, setOpen] = useState(false);
  const [search, setSearch] = useState('');
  const chosen = options.find((option) => option.id === value);
  const text = chosen?.label ?? (value ? value : t('common.choose'));
  const needle = search.replace(/\s+/g, ' ').trim().toLocaleLowerCase();
  const shown = needle ? options.filter((option) => option.label.toLocaleLowerCase().includes(needle)) : options;
  const close = () => {
    setOpen(false);
    setSearch('');
  };
  const pick = (id: string) => {
    haptic('selection');
    onChange(id);
    close();
  };
  return (
    <View ref={fieldRef} collapsable={false} style={{ gap: layout.labelGap }}>
      <FieldLabel label={label} required={required} />
      <AnimatedPressable
        scale="card"
        disabled={disabled}
        accessibilityRole="button"
        accessibilityLabel={`${label}: ${text}`}
        onPress={() => setOpen(true)}
        style={{ minHeight: layout.fieldHeight, flexDirection: 'row', alignItems: 'center', gap: space.sm, paddingHorizontal: space.md, paddingVertical: space.sm, borderRadius: radius.input, ...fieldFrame(colors, { error: shownError, disabled }) }}
      >
        <AppText muted={!chosen && !value} style={{ flex: 1 }}>{text}</AppText>
        <Glyph name="down" size={16} color={colors.muted} />
      </AnimatedPressable>
      <FieldMessage error={shownError} />
      <BottomSheet
        visible={open}
        title={label}
        onClose={close}
        header={searchable || options.length >= SEARCH_FROM ? <AppInput label={t('masters.search')} value={search} onChangeText={setSearch} autoCorrect={false} /> : undefined}
      >
        {options.length === 0 ? <AppText muted>{emptyText ?? t('common.nothingToChoose')}</AppText> : null}
        {options.length > 0 && shown.length === 0 ? <AppText muted>{t('common.noMatch')}</AppText> : null}
        {shown.length > 0 ? (
          <ListGroup>
            {clearable && value ? <ListItem key="clear" title={t('common.clearChoice')} selected={false} onPress={() => pick('')} /> : null}
            {shown.map((option) => (
              <ListItem key={option.id} title={option.label} selected={option.id === value} onPress={() => pick(option.id)} />
            ))}
          </ListGroup>
        ) : null}
      </BottomSheet>
    </View>
  );
}
