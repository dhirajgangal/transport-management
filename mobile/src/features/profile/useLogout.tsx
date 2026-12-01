import { useState } from 'react';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { ConfirmationDialog } from '@/components/ConfirmationDialog';
import { useSessionStore } from '@/stores/sessionStore';

/** One logout path: confirm, sign out through the session store, then show the login screen. */
export function useLogout() {
  const { t } = useTranslation();
  const router = useRouter();
  const signOut = useSessionStore((state) => state.signOut);
  const [confirming, setConfirming] = useState(false);
  const [failed, setFailed] = useState(false);
  const dialog = (
    <ConfirmationDialog
      visible={confirming}
      title={t('common.logoutConfirmTitle')}
      body={t('common.logoutBody')}
      confirmLabel={t('common.logout')}
      tone="danger"
      onCancel={() => setConfirming(false)}
      onConfirm={() => {
        setConfirming(false);
        void signOut()
          .then(() => router.replace('/login'))
          .catch(() => setFailed(true));
      }}
    />
  );
  return { request: () => { setFailed(false); setConfirming(true); }, dialog, error: failed ? t('error.body') : null };
}
