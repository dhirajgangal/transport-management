import { fireEvent, render, screen } from '@testing-library/react-native';
import { SafeAreaProvider } from 'react-native-safe-area-context';

import '@/i18n';
import { AppInput } from '@/components/AppInput';
import { RequiredCheck } from '@/components/FieldParts';
import { liveText } from '@/i18n/liveText';
import { SelectInput } from '@/components/SelectInput';
import { ThemeProvider } from '@/theme/ThemeProvider';

const metrics = { frame: { x: 0, y: 0, width: 360, height: 800 }, insets: { top: 0, left: 0, right: 0, bottom: 0 } };
const wrap = (node: React.ReactNode) => (
  <SafeAreaProvider initialMetrics={metrics}><ThemeProvider preference="light">{node}</ThemeProvider></SafeAreaProvider>
);

describe('messages follow the language', () => {
  it('shows a stored message in the language now chosen', () => {
    expect(liveText('This field is required.', 'gu')).toBe('આ માહિતી જરૂરી છે.');
    expect(liveText('આ માહિતી જરૂરી છે.', 'en')).toBe('This field is required.');
    expect(liveText('Server said no.', 'hi')).toBe('Server said no.');
  });

  it('says required under an empty marked field once the form is refused', async () => {
    const form = (value: string) => wrap(<RequiredCheck notice="This field is required."><AppInput required label="Name" value={value} /><AppInput label="Notes" value="" /></RequiredCheck>);
    const view = await render(form(''));
    expect(screen.getAllByText('Required')).toHaveLength(1);
    await view.rerender(form('Asha'));
    expect(screen.queryByText('Required')).toBeNull();
  });
});

describe('form controls', () => {
  it('marks a required field without changing its name', async () => {
    await render(wrap(<AppInput required label="Name" value="Asha" error="This field is required." />));
    expect(screen.getByLabelText('Name').props.value).toBe('Asha');
    expect(screen.getByLabelText('Name').props.accessibilityHint).toBeTruthy();
    expect(screen.getByText('This field is required.')).toBeTruthy();
  });

  it('does not open a disabled choice', async () => {
    await render(wrap(<SelectInput disabled label="Vehicle" value="" options={[{ id: '1', label: 'GJ01' }]} onChange={() => undefined} />));
    await fireEvent.press(screen.getByRole('button', { name: /Vehicle/ }));
    expect(screen.queryByText('GJ01')).toBeNull();
  });
});
