import { useEffect } from 'react';
import { Redirect } from 'expo-router';

import { AnimatedSplash } from '@/components/brand/AnimatedSplash';
import { signedOutStart, usePreferenceStore } from '@/stores/preferenceStore';
import { useSessionStore } from '@/stores/sessionStore';

export default function Index() {
  const restore = useSessionStore((state) => state.restore);
  const booting = useSessionStore((state) => state.booting);
  const destination = useSessionStore((state) => state.destination);
  const pinSetupRequired = useSessionStore((state) => state.pinSetupRequired);

  useEffect(() => {
    void restore();
  }, [restore]);

  if (booting) {
    return <AnimatedSplash />;
  }

  if (destination === 'home' && pinSetupRequired) {
    return <Redirect href="/pin-setup" />;
  }
  if (destination === 'home') {
    return <Redirect href="/(app)/home" />;
  }
  if (destination === 'companies') {
    return <Redirect href="/companies" />;
  }
  if (destination === 'expired') {
    return <Redirect href="/expired" />;
  }
  if (destination === 'offline') {
    return <Redirect href="/offline" />;
  }
  if (destination === 'error') {
    return <Redirect href="/error" />;
  }
  if (destination === 'denied') {
    return <Redirect href="/denied" />;
  }
  return <SignedOut />;
}

/** A signed-out device resumes the introduction where it stopped, then goes to sign in. */
function SignedOut() {
  return <Redirect href={usePreferenceStore(signedOutStart)} />;
}
