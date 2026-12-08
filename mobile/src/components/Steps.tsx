import { useEffect, useState } from 'react';
import { BackHandler, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppText } from '@/components/AppText';
import { useTheme } from '@/theme/ThemeProvider';
import { space } from '@/theme/tokens';

/**
 * Where a long form is. Only the visible step changes: the values stay in the form, so going back
 * and forth loses nothing, and nothing is sent until the last step is saved.
 */
export function useSteps(count: number) {
  const [chosen, setStep] = useState(0);
  const step = Math.min(chosen, Math.max(count - 1, 0));
  // The phone's back button goes to the previous step before it leaves the form.
  useEffect(() => {
    if (step === 0) return undefined;
    const listener = BackHandler.addEventListener('hardwareBackPress', () => {
      setStep(step - 1);
      return true;
    });
    return () => listener.remove();
  }, [step]);
  return {
    step,
    first: step === 0,
    last: step >= count - 1,
    next: () => setStep(Math.min(step + 1, count - 1)),
    back: () => setStep(Math.max(step - 1, 0)),
    // Stable, so it can be an effect dependency.
    goTo: setStep,
  };
}

/** "Step 2 of 4 — Route and dates", with one bar per step. */
export function StepProgress({ step, titles }: { step: number; titles: string[] }) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const label = t('steps.of', { step: step + 1, count: titles.length });
  return (
    <View accessible accessibilityRole="header" accessibilityLabel={`${label}. ${titles[step]}`} style={{ gap: space.sm }}>
      <View style={{ flexDirection: 'row', gap: space.xs }}>
        {titles.map((title, index) => (
          <View key={title} style={{ flex: 1, height: 6, borderRadius: 3, backgroundColor: index <= step ? colors.primary : colors.line }} />
        ))}
      </View>
      <AppText variant="caption" muted>{label}</AppText>
      <AppText variant="heading" weight="semibold">{titles[step]}</AppText>
    </View>
  );
}

export function StepFooter({ steps, submitLabel, onSubmit, onNext, loading, message }: {
  steps: ReturnType<typeof useSteps>;
  submitLabel: string;
  onSubmit: () => void;
  /** Checks the visible step; it moves on only when this returns true. */
  onNext?: () => boolean;
  loading?: boolean;
  message?: string;
}) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  return (
    <>
      {message ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{message}</AppText> : null}
      <View style={{ flexDirection: 'row', gap: space.sm }}>
        {steps.first ? null : <AppButton label={t('common.back')} variant="secondary" style={{ flex: 1 }} onPress={steps.back} />}
        <AppButton
          label={steps.last ? submitLabel : t('steps.next')}
          trailing="›"
          loading={loading}
          style={{ flex: 2 }}
          onPress={() => {
            if (steps.last) onSubmit();
            else if (!onNext || onNext()) steps.next();
          }}
        />
      </View>
    </>
  );
}
