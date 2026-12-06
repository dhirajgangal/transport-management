import { useState } from 'react';
import { fireEvent, render, renderHook, screen } from '@testing-library/react-native';

import { AppInput } from '@/components/AppInput';
import { AppText } from '@/components/AppText';
import { RequiredCheck } from '@/components/FieldParts';
import { periodRange } from '@/features/home/dashboardData';
import { useServerErrors } from '@/features/shared/useServerErrors';
import i18n from '@/i18n';
import { ThemeProvider } from '@/theme/ThemeProvider';

jest.mock('expo-router', () => ({ useRouter: () => ({}) }));

describe('required message', () => {
  function Form() {
    const [name, setName] = useState('');
    const notice = i18n.t('validation.required');
    return (
      <RequiredCheck notice={notice}>
        <AppInput required label="Name" value={name} onChangeText={setName} />
        <AppText accessibilityLiveRegion="polite">{notice}</AppText>
      </RequiredCheck>
    );
  }

  it('goes once the empty field is filled, and comes back if it is emptied', async () => {
    await render(<ThemeProvider preference="light"><Form /></ThemeProvider>);
    const sentence = i18n.t('validation.required');
    expect(screen.getByText(sentence)).toBeOnTheScreen();
    await fireEvent.changeText(screen.getByLabelText(/Name/), 'A');
    expect(screen.queryByText(sentence)).toBeNull();
    await fireEvent.changeText(screen.getByLabelText(/Name/), '');
    expect(screen.getByText(sentence)).toBeOnTheScreen();
  });
});

describe('server field errors', () => {
  it('sits under its field until that field changes', async () => {
    const failure = { fieldErrors: { amount: ['Too large'] } };
    const hook = await renderHook(({ error, amount }: { error: unknown; amount: string }) => useServerErrors(error, { amount }), {
      initialProps: { error: null as unknown, amount: '5' },
    });
    await hook.rerender({ error: failure, amount: '5' });
    expect(hook.result.current('amount')).toBe('Too large');
    await hook.rerender({ error: failure, amount: '4' });
    expect(hook.result.current('amount')).toBeUndefined();
  });
});

describe('cash flow period', () => {
  it('uses the business date in India, across a year end', () => {
    const now = new Date('2026-12-31T20:00:00Z');
    expect(periodRange('month', now)).toEqual({ from: '2027-01-01', to: '2027-01-01' });
    expect(periodRange('last', now)).toEqual({ from: '2026-12-01', to: '2026-12-31' });
  });
});
