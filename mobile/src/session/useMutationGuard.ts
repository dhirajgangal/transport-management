import { useEffect, useRef, useState, useSyncExternalStore } from 'react';

import { currentIdentity, subscribeIdentity } from '@/session/identityBoundary';
import { idleMutation, runGuardedMutation, type MutationState } from '@/session/mutationGuard';

export function useMutationGuard(scope: string, fallback: string) {
  const { generation } = useSyncExternalStore(subscribeIdentity, currentIdentity, currentIdentity);
  const mounted = useRef(false);
  const [attempt, setAttempt] = useState<{ generation: number; state: MutationState }>();
  useEffect(() => {
    mounted.current = true;
    return () => { mounted.current = false; };
  }, []);

  return {
    generation,
    ...(attempt?.generation === generation ? attempt.state : idleMutation),
    submit<T>(action: (assertCurrent: () => void) => Promise<T>, onSuccess?: (result: T) => void) {
      return runGuardedMutation({
        scope, generation, fallback, action, onSuccess,
        mounted: () => mounted.current,
        publish: (state) => setAttempt({ generation, state }),
      });
    },
  };
}
