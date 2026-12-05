import { useEffect, useState, useSyncExternalStore } from 'react';

import { currentIdentity, subscribeIdentity } from '@/session/identityBoundary';
import { loadSavedTransfer, subscribeSavedTransfer, type PendingKind, type SavedTransfer } from './pendingTransfer';

export type SavedTransferView = SavedTransfer | { state: 'loading' } | { state: 'unavailable' };

/** The saved transfer for the current identity. A new transfer is offered only once this reads `none`. */
export function useSavedTransfer(enabled: boolean, kind: PendingKind = 'transfer') {
  const { generation } = useSyncExternalStore(subscribeIdentity, currentIdentity, currentIdentity);
  const [attempt, setAttempt] = useState(0);
  const [loaded, setLoaded] = useState<{ generation: number; kind: PendingKind; saved: SavedTransferView }>();

  useEffect(() => {
    if (!enabled) return undefined;
    let active = true;
    let latest = 0;
    const read = () => {
      const turn = ++latest;
      const show = (saved: SavedTransferView) => {
        if (active && turn === latest) setLoaded({ generation, kind, saved });
      };
      void loadSavedTransfer(kind).then(show, () => show({ state: 'unavailable' }));
    };
    read();
    const unsubscribe = subscribeSavedTransfer(read);
    return () => {
      active = false;
      unsubscribe();
    };
  }, [attempt, enabled, generation, kind]);

  const saved: SavedTransferView = loaded?.generation === generation && loaded.kind === kind ? loaded.saved : { state: 'loading' };
  return { saved, retry: () => setAttempt((value) => value + 1) };
}
