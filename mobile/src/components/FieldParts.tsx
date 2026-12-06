import { useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { Text } from 'react-native';

import { AppText } from '@/components/AppText';
import { RequiredState } from '@/components/requiredContext';
import { fieldRequiredText, isRequiredText, useLiveText } from '@/i18n/liveText';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useTheme } from '@/theme/ThemeProvider';
import type { ThemeColors } from '@/theme/tokens';

/** Wraps a form: every empty required field then says so under itself, until it is filled. */
export function RequiredCheck({ notice, children }: { notice: string | null; children: ReactNode }) {
  const missing = isRequiredText(notice);
  const [empty, setEmpty] = useState({ count: 0, seen: false });
  const report = useCallback((delta: number) => {
    setEmpty((current) => ({ count: current.count + delta, seen: current.seen || delta > 0 }));
  }, []);
  // A new refusal starts counting afresh.
  if (!missing && empty.seen && empty.count === 0) {
    setEmpty({ count: 0, seen: false });
  }
  const value = useMemo(() => ({ missing, resolved: missing && empty.seen && empty.count === 0, report }), [missing, empty, report]);
  return <RequiredState.Provider value={value}>{children}</RequiredState.Provider>;
}

/** The field's own error, or "required" when the form was refused and this one is still empty. */
export function useFieldError(error: string | undefined, required: boolean | undefined, value: string | undefined): string | undefined {
  const { missing, report } = useContext(RequiredState);
  const locale = usePreferenceStore((state) => state.locale);
  const empty = missing && Boolean(required) && !value?.trim();
  useEffect(() => {
    if (!empty) return undefined;
    report(1);
    return () => report(-1);
  }, [empty, report]);
  if (error) return error;
  return empty ? fieldRequiredText(locale) : undefined;
}

/** The label every field wears. The asterisk is drawn only; screen readers get a hint on the control. */
export function FieldLabel({ label, required }: { label: string; required?: boolean }) {
  const { colors } = useTheme();
  // One text node: beside a second one, Android measured a Hindi label short and hid its last word.
  return (
    <AppText variant="label">
      {/* The name stays its own node, so it is still found and read as written. */}
      <Text>{label}</Text>
      {required ? <Text accessibilityElementsHidden importantForAccessibility="no" style={{ color: colors.error }}>{' *'}</Text> : null}
    </AppText>
  );
}

/** Under a field: the reason it was refused, otherwise its hint. */
export function FieldMessage({ error, helper }: { error?: string; helper?: string }) {
  const { colors } = useTheme();
  const live = useLiveText();
  if (error) {
    return <AppText variant="caption" accessibilityLiveRegion="polite" style={{ color: colors.error }}>{live(error)}</AppText>;
  }
  return helper ? <AppText variant="caption" muted>{helper}</AppText> : null;
}

/** One border and fill for every control, so focused, refused and locked look alike everywhere. */
export function fieldFrame(colors: ThemeColors, state: { error?: string; focused?: boolean; disabled?: boolean; fill?: 'card' | 'soft' }) {
  return {
    borderWidth: 1,
    borderColor: state.error ? colors.error : state.focused ? colors.primaryText : colors.line,
    backgroundColor: state.disabled || state.fill === 'soft' ? colors.soft : colors.background,
  };
}
