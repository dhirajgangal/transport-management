import { fireEvent, render, screen } from '@testing-library/react-native';

import { scenes } from '@/components/art/scenes';
import { Illustration, sceneFor, type Scene } from '@/components/Illustration';
import { NoResultsState } from '@/components/NoResultsState';
import '@/i18n';
import { ThemeProvider } from '@/theme/ThemeProvider';

const show = (node: React.ReactElement) => render(<ThemeProvider preference="light">{node}</ThemeProvider>);

describe('empty states', () => {
  it('picks a drawing that matches the subject', () => {
    expect(sceneFor('trip')).toBe('trips');
    expect(sceneFor('diesel')).toBe('diesel');
    expect(sceneFor('document')).toBe('documents');
  });

  it('offers to clear a search that matched nothing', async () => {
    const onClear = jest.fn();
    await show(<NoResultsState onClear={onClear} />);
    await fireEvent.press(screen.getByRole('button', { name: 'Clear search and filters' }));
    expect(onClear).toHaveBeenCalled();
  });

  it('draws every scene in light and dark', async () => {
    for (const preference of ['light', 'dark'] as const) {
      for (const scene of Object.keys(scenes) as Scene[]) {
        const view = await render(<ThemeProvider preference={preference}><Illustration scene={scene} /></ThemeProvider>);
        expect(screen.getByTestId(`illustration-${scene}`, { includeHiddenElements: true })).toBeTruthy();
        await view.unmount();
      }
    }
  });
});
