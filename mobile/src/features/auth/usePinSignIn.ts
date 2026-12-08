import { useRef, useState } from 'react';
import { Platform } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import type { ClassifiedError } from '@/api/errors';
import type { PinCompany } from '@/api/types';
import { getOrCreateDeviceUuid } from '@/security/deviceIdentity';
import { secureStore } from '@/security/secureStore';
import { useSessionStore } from '@/stores/sessionStore';

/** The number only, never the PIN, so a returning person types just the PIN. */
export const MOBILE_KEY = 'transportpro.pinMobile';

export function useOpenAfterSignIn() {
  const router = useRouter();
  return () => {
    const { destination, pinSetupRequired } = useSessionStore.getState();
    router.replace(destination === 'companies' ? '/companies' : destination === 'denied' ? '/denied' : pinSetupRequired ? '/pin-setup' : '/(app)/home');
  };
}

/**
 * Number and PIN to a session. The server may first ask which company (only after the PIN is right)
 * or, for an owner on a new phone, for the code it emailed.
 */
export function usePinSignIn(onSignedIn: () => void) {
  const { t } = useTranslation();
  const signInWithPin = useSessionStore((state) => state.signInWithPin);
  const [companies, setCompanies] = useState<PinCompany[] | null>(null);
  const [emailHint, setEmailHint] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [companyId, setCompanyId] = useState<number | undefined>(undefined);
  const inFlight = useRef(false);

  const reset = () => {
    setCompanies(null);
    setEmailHint(null);
    setCompanyId(undefined);
    setError(null);
  };

  const submit = async (mobile: string, pin: string, choice: { companyId?: number; emailCode?: string } = {}) => {
    if (inFlight.current) return;
    inFlight.current = true;
    setBusy(true);
    setError(null);
    const chosen = choice.companyId ?? companyId;
    try {
      const step = await signInWithPin({
        mobile: mobile.trim(),
        pin,
        companyId: chosen,
        emailCode: choice.emailCode,
        deviceUuid: await getOrCreateDeviceUuid(secureStore),
        platform: Platform.OS,
      });
      setCompanyId(chosen);
      if (step && 'companies' in step) {
        setCompanies(step.companies);
        return;
      }
      if (step) {
        setCompanies(null);
        setEmailHint(step.emailHint);
        return;
      }
      await secureStore.set(MOBILE_KEY, mobile.trim()).catch(() => undefined);
      onSignedIn();
    } catch (failure) {
      const classified = failure as ClassifiedError;
      // A wrong code keeps the code step; anything else goes back to number and PIN.
      if (classified.code !== 'code_invalid') reset();
      setError(classified.kind === 'rate_limited' && classified.code !== 'pin_locked' && classified.code !== 'code_limit'
        ? t('auth.rateLimited')
        : classified.message || t('error.body'));
    } finally {
      inFlight.current = false;
      setBusy(false);
    }
  };

  return { companies, emailHint, error, busy, submit, reset, setError };
}
