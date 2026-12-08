import { useState } from 'react';
import { useWindowDimensions, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AnimatedPressable } from '@/components/AnimatedPressable';
import { AppText } from '@/components/AppText';
import { BottomSheet } from '@/components/BottomSheet';
import { CategoryIcon } from '@/components/CategoryIcon';
import { FieldMessage, useFieldError } from '@/components/FieldParts';
import type { NamedOption } from '@/features/masters/masterApi';
import { rankByUse, useCategoryUsage } from '@/features/operations/categoryUsage';
import { categoryName } from '@/features/shared/categoryName';
import { useTheme } from '@/theme/ThemeProvider';
import { radius, space } from '@/theme/tokens';

/** The costs entered most on the road, in the order of the reference screens. */
const COMMON = ['loading_labour', 'unloading_labour', 'entry_fee', 'gate_pass_fee', 'pan_mava', 'greasing', 'ticket_fare', 'roadside_garage', 'other_driver'];

/** Tiles shown before "More": two rows of three with the "More" tile, so the amount stays in view. */
const FIRST = 5;

/**
 * The one category control: large picture tiles for the costs this phone enters most, and a single
 * "more" tile that opens every other category, also as pictures.
 */
export function CategoryShortcuts({ categories, value, onChange, onPicked, error }: { categories: NamedOption[]; value: string; onChange: (id: string) => void; onPicked?: () => void; error?: string }) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const shownError = useFieldError(error, true, value);
  const [open, setOpen] = useState(false);
  // Once a cost is chosen the grid folds away, so the amount box comes into view.
  const [picking, setPicking] = useState(false);
  const { fontScale, width: screen } = useWindowDimensions();
  // Three across on a normal phone; fewer when large text would break words apart.
  const columns = fontScale > 1.5 ? 1 : fontScale > 1.15 || screen < 340 ? 2 : screen >= 700 ? 5 : 3;
  const named = (item: NamedOption) => categoryName(t, item.label, item.code);
  const counts = useCategoryUsage((state) => state.counts);
  const known = categories.flatMap((item) => (item.code ? [item.code] : []));
  const ranked = rankByUse([...COMMON.filter((code) => known.includes(code)), ...known.filter((code) => !COMMON.includes(code))], counts);
  const byCode = (code: string) => categories.find((item) => item.code === code);
  const primary = (ranked.length > 0 ? ranked.flatMap((code) => byCode(code) ?? []) : categories).slice(0, FIRST);
  const rest = categories.filter((item) => !primary.includes(item));
  const pick = (id: string) => {
    setPicking(false);
    setOpen(false);
    onChange(id);
    onPicked?.();
  };
  const chosenRest = rest.find((item) => String(item.id) === value);
  const chosen = categories.find((item) => String(item.id) === value);
  const tile = (key: string, label: string, code: string | undefined, selected: boolean, onPress: () => void) => (
    <View key={key} style={{ width: `${100 / columns}%`, paddingHorizontal: space.xs }}>
      <AnimatedPressable
        scale="card"
        feedback="selection"
        accessibilityRole="button"
        accessibilityState={{ selected }}
        accessibilityLabel={label}
        onPress={onPress}
        style={{ flexGrow: 1, minHeight: 88, alignItems: 'center', justifyContent: 'center', gap: space.xs, padding: space.sm, borderRadius: radius.input, borderWidth: selected ? 2 : 1, borderColor: selected ? colors.primary : colors.line, backgroundColor: selected ? colors.soft : colors.card }}
      >
        <CategoryIcon code={code} color={colors.primaryText} />
        <AppText variant="caption" weight={selected ? 'bold' : 'regular'} style={{ alignSelf: 'stretch', textAlign: 'center' }}>{label}</AppText>
      </AnimatedPressable>
    </View>
  );
  return (
    <View style={{ gap: space.sm }}>
      <AppText variant="label">{t('entry.whatExpense')}</AppText>
      <View style={{ flexDirection: 'row', flexWrap: 'wrap', marginHorizontal: -space.xs, rowGap: space.sm }}>
        {chosen && !picking ? (
          <>
            {tile(String(chosen.id), named(chosen), chosen.code, true, () => setPicking(true))}
            {tile('change', t('entry.changeCategory'), undefined, false, () => setPicking(true))}
          </>
        ) : (
          <>
            {primary.map((item) => tile(String(item.id), named(item), item.code, value === String(item.id), () => pick(String(item.id))))}
            {rest.length > 0 ? tile('more', chosenRest ? named(chosenRest) : t('entry.moreCategories'), chosenRest?.code, Boolean(chosenRest), () => setOpen(true)) : null}
          </>
        )}
      </View>
      <FieldMessage error={shownError} />
      <BottomSheet visible={open} title={t('entry.whatExpense')} onClose={() => setOpen(false)}>
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', marginHorizontal: -space.xs, rowGap: space.sm }}>
          {rest.map((item) => tile(`sheet-${item.id}`, named(item), item.code, value === String(item.id), () => pick(String(item.id))))}
        </View>
      </BottomSheet>
    </View>
  );
}
