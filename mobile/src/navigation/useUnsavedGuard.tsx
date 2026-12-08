import { useState, useSyncExternalStore } from 'react';
import { usePreventRemove } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { ConfirmationDialog } from '@/components/ConfirmationDialog';
import { currentIdentity, subscribeIdentity } from '@/session/identityBoundary';

/**
 * Asks before a form with typed data is left, whether by the header, Android back or the iOS gesture.
 *
 * The guard never holds a screen across an identity change: after logout, session expiry or a company
 * switch it is off, so no earlier user's or company's form can be kept on screen. Call `leave` for
 * the screen's own navigation after a successful save. A form that is filled in before anyone signs
 * in, such as company registration, passes `signedOut`.
 */
export function useUnsavedGuard(dirty: boolean, { signedOut = false }: { signedOut?: boolean } = {}) {
  const { t } = useTranslation();
  const identity = useSyncExternalStore(subscribeIdentity, currentIdentity, currentIdentity);
  const [openedBy] = useState(() => identity.generation);
  const [released, setReleased] = useState(false);
  const [proceed, setProceed] = useState<(() => void) | null>(null);
  const armed = dirty && !released && identity.generation === openedBy && (signedOut || identity.userId !== null);
  const disable = usePreventRemove(armed, ({ repeat }) => setProceed(() => repeat));

  const leave = (navigate: () => void) => {
    setReleased(true);
    disable?.();
    navigate();
  };

  const dialog = (
    <ConfirmationDialog
      visible={proceed !== null && armed}
      title={t('common.discardTitle')}
      body={t('common.discardBody')}
      confirmLabel={t('common.discard')}
      cancelLabel={t('common.keepEditing')}
      tone="danger"
      onCancel={() => setProceed(null)}
      onConfirm={() => {
        const next = proceed;
        setProceed(null);
        if (next) {
          leave(next);
        }
      }}
    />
  );
  return { dialog, leave };
}
