import { shouldEndSession, type ClassifiedError } from '@/api/errors';
import {
  currentIdentity,
  identityChangedError,
  isCurrentGeneration,
  isIdentityChanged,
  isProtectedWorkPaused,
} from '@/session/identityBoundary';

export type MutationState = { submitting: boolean; error: string | null };
export const idleMutation: MutationState = { submitting: false, error: null };

const active = new Set<string>();

function mutationError(error: unknown, fallback: string): string | null {
  if (isIdentityChanged(error)) return null;
  if (typeof error === 'object' && error !== null && 'kind' in error && 'message' in error) {
    const classified = error as ClassifiedError;
    if (shouldEndSession(classified) || classified.kind === 'cancelled') return null;
    return classified.message || fallback;
  }
  return fallback;
}

/** Runs one attempt. Multi-step actions must check identity before each deferred write. */
export async function runGuardedMutation<T>(options: {
  scope: string;
  generation: number;
  mounted: () => boolean;
  publish: (state: MutationState) => void;
  fallback: string;
  action: (assertCurrent: () => void) => Promise<T>;
  onSuccess?: (result: T) => void;
}): Promise<void> {
  const { scope, generation, mounted, publish, fallback, action, onSuccess } = options;
  const isCurrent = () => mounted() && isCurrentGeneration(generation) && !isProtectedWorkPaused();
  const { userId, companyId } = currentIdentity();
  const key = JSON.stringify([generation, scope]);
  if (!isCurrent() || userId === null || companyId === null || active.has(key)) return;

  active.add(key);
  let error: string | null = null;
  try {
    publish({ submitting: true, error: null });
    const result = await action(() => {
      if (!isCurrent()) throw identityChangedError();
    });
    if (isCurrent()) onSuccess?.(result);
  } catch (reason) {
    error = mutationError(reason, fallback);
  } finally {
    active.delete(key);
    if (mounted() && isCurrentGeneration(generation)) {
      publish({ submitting: false, error: isCurrent() ? error : null });
    }
  }
}
