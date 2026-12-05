import { uuid } from 'expo';

import { currentIdentity, identityChangedError, isCurrentGeneration, isProtectedWorkPaused } from './identityBoundary';

export function newIdempotencyKey(): string {
  return uuid.v4();
}

type Payload = string | { name: string; bytes: Uint8Array };

function samePayload(a: Payload, b: Payload): boolean {
  if (typeof a === 'string' || typeof b === 'string') return a === b;
  return a.name === b.name && a.bytes.length === b.bytes.length && a.bytes.every((value, i) => value === b.bytes[i]);
}

const replayWindow = 7 * 24 * 60 * 60 * 1000;

function requireReconciliation(): never {
  throw {
    kind: 'conflict', code: 'verify_previous_submission', status: 409,
    message: 'Check the previous submission in the records before starting a new entry.',
    requestId: null, fieldErrors: {},
  };
}

/** One form or picker intent, held in memory. The caller explicitly replaces it after success. */
export function createOperationIntent(identity = currentIdentity()) {
  let previous: { path: string; payload: Payload; key: string; started: number } | undefined;
  let uncertain = false;
  let busy = false;
  let complete = false;

  return async function submit<T>(
    path: string, payload: Payload, replaySupported: boolean, send: (key: string) => Promise<T>,
  ): Promise<T> {
    if (!identity.userId || !identity.companyId || !isCurrentGeneration(identity.generation) || isProtectedWorkPaused()) {
      throw identityChangedError();
    }
    if (busy || complete) requireReconciliation();
    const same = previous?.path === path && samePayload(previous.payload, payload);
    if (uncertain && (!same || !replaySupported || Date.now() - previous!.started >= replayWindow)) {
      requireReconciliation();
    }
    if (!previous || !same) previous = { path, payload, key: newIdempotencyKey(), started: Date.now() };
    busy = true;
    try {
      const result = await send(previous.key);
      if (!isCurrentGeneration(identity.generation) || isProtectedWorkPaused()) throw identityChangedError();
      complete = true;
      previous = undefined;
      return result;
    } catch (error) {
      // A later rejection cannot establish the outcome of an earlier lost response.
      const status = (error as { status?: number } | null)?.status;
      if (!status || status >= 500 || status === 408) uncertain = true;
      // A 422 is a definite refusal and the server keeps it under this key, so a retry (perhaps after
      // the user fixed the cause elsewhere) needs a new one. Never after an unanswered attempt.
      if (status === 422 && !uncertain) previous = undefined;
      throw error;
    } finally {
      busy = false;
    }
  };
}
