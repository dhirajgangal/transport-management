/**
 * A money entry is saved on the device before it is sent, so an unconfirmed result survives a restart.
 * A resend repeats the same bytes under the same Idempotency-Key. Discarding asks the server to settle
 * the key first, so nothing still travelling can post. One unconfirmed entry per record at a time.
 */
import { useEffect, useState, useSyncExternalStore } from 'react';

import { shouldEndSession, type ClassifiedError } from '@/api/errors';
import { api } from '@/api/runtime';
import { apiBaseUrl } from '@/config/env';
import i18n from '@/i18n';
import { secureStore } from '@/security/secureStore';
import { currentIdentity, identityChangedError, isCurrentGeneration, isProtectedWorkPaused, subscribeIdentity } from '@/session/identityBoundary';
import { newIdempotencyKey } from '@/session/operationIntent';

export type SavedSubmission = {
  path: string;
  body: Record<string, unknown>;
  key: string;
  title: string;
  /** What the user confirmed, shown while the result is unknown. */
  summary: string;
  createdAt: number;
};

/** The server forgets a key after seven days; a later resend could post a second time. */
const RESEND_LIMIT = 6 * 24 * 60 * 60 * 1000;

const listeners = new Set<() => void>();
const notify = () => listeners.forEach((listener) => listener());

function owner(scope: string) {
  const { userId, companyId, generation } = currentIdentity();
  if (userId === null || companyId === null || isProtectedWorkPaused()) throw identityChangedError();
  const server = apiBaseUrl.replace(/[^A-Za-z0-9_-]/g, '_');
  return { generation, key: `tp.submission.${scope}.${userId}.${companyId}.${server}` };
}

export async function loadSubmission(scope: string): Promise<SavedSubmission | null> {
  const raw = await secureStore.get(owner(scope).key);
  if (!raw) return null;
  try {
    const value = JSON.parse(raw) as SavedSubmission;
    return typeof value.path === 'string' && typeof value.key === 'string' && value.body ? value : null;
  } catch {
    return null;
  }
}

export async function sendSubmission(scope: string, entry: Pick<SavedSubmission, 'path' | 'body' | 'title' | 'summary'>): Promise<void> {
  const where = owner(scope);
  if (await loadSubmission(scope)) throw refusal('submission_pending', i18n.t('submission.pending'));
  const key = newIdempotencyKey();
  const record: SavedSubmission = { ...entry, body: { ...entry.body, client_uuid: key }, key, createdAt: Date.now() };
  try {
    await secureStore.set(where.key, JSON.stringify(record));
  } catch {
    throw refusal('submission_not_saved', i18n.t('submission.notSaved'));
  }
  notify();
  if (!isCurrentGeneration(where.generation)) throw identityChangedError();
  await post(scope, record);
}

export async function resendSubmission(scope: string): Promise<void> {
  const record = await loadSubmission(scope);
  if (!record) return;
  if (Date.now() - record.createdAt > RESEND_LIMIT) throw refusal('submission_too_old', i18n.t('submission.tooOld'));
  await post(scope, record);
}

/** `posted` when the server had already recorded it; `cancelled` when it never will. */
export async function discardSubmission(scope: string): Promise<'posted' | 'cancelled'> {
  const record = await loadSubmission(scope);
  if (!record) return 'cancelled';
  const where = owner(scope);
  const state = await settle(record.key);
  await forget(where.key);
  return state;
}

async function settle(key: string): Promise<'posted' | 'cancelled'> {
  const response = await api.request({ method: 'POST', path: `/submissions/${key}/cancel` });
  const state = (response.data as { state?: unknown } | null)?.state;
  if (state !== 'posted' && state !== 'cancelled') throw refusal('submission_unconfirmed', i18n.t('submission.unconfirmed'));
  return state;
}

async function post(scope: string, record: SavedSubmission): Promise<void> {
  const where = owner(scope);
  try {
    await api.request({ method: 'POST', path: record.path, body: record.body, idempotencyKey: record.key });
  } catch (error) {
    const failure = (error ?? {}) as Partial<ClassifiedError>;
    if (!isCurrentGeneration(where.generation) || shouldEndSession(failure as ClassifiedError)) throw error;
    // The EMI is recorded and waits for its split, so there is nothing to resend.
    if (failure.code !== 'loan_breakdown_pending') {
      if (failure.status !== 422) throw refusal('submission_unconfirmed', i18n.t('submission.unconfirmed'));
      // Refused for its content. Settle the key before forgetting it.
      const state = await settle(record.key).catch(() => null);
      if (state === null) throw refusal('submission_unconfirmed', i18n.t('submission.unconfirmed'));
      await forget(where.key);
      if (state === 'cancelled') throw error;
      return;
    }
  }
  await forget(where.key);
}

async function forget(key: string): Promise<void> {
  // A record that cannot be removed stays visible; the server answers its resend with the original.
  await secureStore.remove(key).catch(() => undefined);
  notify();
}

function refusal(code: string, message: string) {
  return { kind: 'conflict', status: 409, code, message, fieldErrors: {}, requestId: null };
}

/** `undefined` while reading, so no new entry is offered before the answer is known. */
export function useSavedSubmission(scope: string): SavedSubmission | null | undefined {
  const { generation } = useSyncExternalStore(subscribeIdentity, currentIdentity, currentIdentity);
  const [loaded, setLoaded] = useState<{ at: string; record: SavedSubmission | null }>();
  const at = `${generation}:${scope}`;
  useEffect(() => {
    let active = true;
    const read = () => {
      void loadSubmission(scope).then((record) => { if (active) setLoaded({ at, record }); }, () => undefined);
    };
    read();
    listeners.add(read);
    return () => {
      active = false;
      listeners.delete(read);
    };
  }, [at, scope]);
  return loaded?.at === at ? loaded.record : undefined;
}
