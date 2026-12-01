/// <reference types="jest" />
/**
 * The real Expo Router with stand-in screens, arranged like the app: a root stack, the signed-in
 * stack, and the tabs at its base. This is not a device test.
 */
import { act } from '@testing-library/react-native';
import { router, Stack, Tabs } from 'expo-router';
import { renderRouter, screen } from 'expo-router/testing-library';
import { Text } from 'react-native';

import { openFreshHome } from '@/navigation/reset';

const page = (name: string) => function Page() { return <Text>{name}</Text>; };

const routes = {
  _layout: () => <Stack />,
  companies: page('companies'),
  '(app)/_layout': {
    unstable_settings: { anchor: '(tabs)' },
    default: () => <Stack />,
  },
  '(app)/(tabs)/_layout': () => (
    <Tabs>
      <Tabs.Screen name="home" />
      <Tabs.Screen name="vehicles" />
      <Tabs.Screen name="trips" />
      <Tabs.Screen name="accounts" />
      <Tabs.Screen name="more" />
    </Tabs>
  ),
  '(app)/(tabs)/home': page('home'),
  '(app)/(tabs)/vehicles': page('vehicles'),
  '(app)/(tabs)/trips': page('trip list'),
  '(app)/(tabs)/accounts': page('accounts'),
  '(app)/(tabs)/more': page('more'),
  '(app)/trips/new': page('new trip'),
  '(app)/trips/[id]/index': page('trip detail'),
  '(app)/partners/index': page('partners'),
  '(app)/partners/[id]/index': page('partner detail'),
  '(app)/masters/index': page('masters hub'),
  '(app)/masters/[kind]/index': page('master list'),
  '(app)/accounts/entry': page('entry'),
};

async function open(initialUrl: string) {
  await renderRouter(routes, { initialUrl });
}

const go = async (step: () => void) => {
  await act(async () => { step(); });
};

describe('signed-in navigation', () => {
  it('returns to Home after a trip opened from Home, and the Trips tab shows the list', async () => {
    await open('/home');
    await go(() => router.push('/(app)/trips/10'));
    expect(screen).toHavePathname('/trips/10');
    await go(() => router.back());
    expect(screen).toHavePathname('/home');
    await go(() => router.navigate('/(app)/trips'));
    expect(screen).toHavePathname('/trips');
    expect(screen.getByText('trip list')).toBeTruthy();
  });

  it('goes back from a partner to the partner list and then to More', async () => {
    await open('/more');
    await go(() => router.push('/(app)/partners'));
    await go(() => router.push('/(app)/partners/3'));
    await go(() => router.back());
    expect(screen).toHavePathname('/partners');
    await go(() => router.back());
    expect(screen).toHavePathname('/more');
  });

  it('keeps the tabs underneath a deep link, so back has a destination', async () => {
    await open('/trips/10');
    expect(screen).toHavePathname('/trips/10');
    expect(router.canGoBack()).toBe(true);
  });

  it.each([
    ['/(app)/vehicles', '/vehicles'],
    ['/(app)/accounts', '/accounts'],
    ['/(app)/trips', '/trips'],
    ['/(app)/home', '/home'],
    ['/(app)/trips/new', '/trips/new'],
    ['/(app)/masters', '/masters'],
    ['/(app)/masters/locations', '/masters/locations'],
    ['/(app)/accounts/entry?kind=receipt', '/accounts/entry'],
  ])('resolves %s', async (href, path) => {
    await open('/more');
    await go(() => router.push(href as '/'));
    expect(screen).toHavePathname(path);
  });

  it('leaves nothing of the previous company behind after a switch', async () => {
    await open('/home');
    await go(() => router.push('/(app)/trips/10'));
    await go(() => router.push('/companies'));
    await go(() => openFreshHome(router));
    expect(screen).toHavePathname('/home');
    expect(router.canGoBack()).toBe(false);
    expect(screen.queryByText('trip detail', { includeHiddenElements: true })).toBeNull();
    await go(() => router.navigate('/(app)/trips'));
    expect(screen.getByText('trip list')).toBeTruthy();
  });

  it('opens a fresh Home when the company is chosen straight after sign-in', async () => {
    await open('/companies');
    await go(() => openFreshHome(router));
    expect(screen).toHavePathname('/home');
    expect(router.canGoBack()).toBe(false);
  });
});
