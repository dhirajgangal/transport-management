import { Redirect } from 'expo-router';

import { PinSetupScreen } from '@/features/auth/PinSetupScreen';
import { useSessionStore } from '@/stores/sessionStore';

export default function PinSetupRoute() {
  const signedIn = useSessionStore((state) => state.user !== null);
  return signedIn ? <PinSetupScreen /> : <Redirect href="/login" />;
}
