/// <reference types="jest" />
/** An account screen can render with no active company, for example while the session is restoring. */
import { render, screen } from '@testing-library/react-native';
import { Text } from 'react-native';

import { usePermissions } from '@/session/usePermissions';
import { useSessionStore } from '@/stores/sessionStore';

jest.mock('@/config/env', () => ({ apiBaseUrl: 'http://api.test' }));
jest.mock('@/security/secureStore', () => ({ secureStore: { get: jest.fn(), set: jest.fn(), remove: jest.fn() } }));
jest.mock('@/features/documents/privateFile', () => ({ clearPrivateAttachmentCache: jest.fn(async () => undefined) }));
jest.mock('@/database/client', () => ({ appDatabaseExecutor: () => null }));

function Probe() {
  return <Text>{`permissions: ${usePermissions().length}`}</Text>;
}

it('renders once with no active company instead of looping', async () => {
  useSessionStore.setState({ active: null });
  await render(<Probe />);
  expect(screen.getByText('permissions: 0')).toBeOnTheScreen();
});
