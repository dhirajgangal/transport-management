/**
 * A transfer is saved in secure storage before it is sent, so an unconfirmed result survives a restart,
 * logout or company switch (ADR-056). Every request made here is a user action. Android's network layer
 * can still redeliver one unchanged; the server's key makes that harmless.
 * Discarding asks the server to cancel the key, so a request still travelling can never post (ADR-057).
 */
import { shouldEndSession, type ClassifiedError } from '@/api/errors';
import { api } from '@/api/runtime';
import { apiBaseUrl } from '@/config/env';
import i18n from '@/i18n';
import { secureStore } from '@/security/secureStore';
import { currentIdentity, identityChangedError, isCurrentGeneration, isProtectedWorkPaused } from '@/session/identityBoundary';
import { newIdempotencyKey } from '@/session/operationIntent';

const PATH = '/accounting/payment-account-transfers';

/** Rejections the server decides from the request's own content. */
const CONTENT_REJECTIONS = ['same_payment_account', 'invalid_transfer_amount'];
const REQUEST_FIELDS = ['client_uuid', 'from_payment_account_id', 'to_payment_account_id', 'transfer_date', 'amount'];

/** Conflicts that mean something already holds this key, so the server is asked what. */
const RECONCILABLE_CONFLICTS = ['transfer_cancelled', 'idempotency_conflict', 'source_posting_conflict'];

export type TransferOutcome = 'posted' | 'cancelled';

type Failure = Partial<ClassifiedError>;

export type TransferDetails = { fromAccountId: string; toAccountId: string; amount: string; date: string };

export type PendingTransfer = {
  version: 1;
  userId: number;
  companyId: number;
  server: string;
  body: {
    amount: string;
    client_uuid: string;
    from_payment_account_id: number;
    to_payment_account_id: number;
    transfer_date: string;
  };
  createdAt: number;
  lastSentAt: number;
  /** From a Retry-After header, by the device clock. No request is made for this transfer before `until`. */
  retryWait?: { from: number; until: number };
};

export type SavedTransfer = { state: 'none' } | { state: 'pending'; record: PendingTransfer } | { state: 'unreadable' };

const listeners = new Set<() => void>();

/** The same waits by a clock the user cannot set, for as long as the app runs. Keyed by transfer UUID. */
const waitsThisRun = new Map<string, number>();

export function subscribeSavedTransfer(listener: () => void): () => void {
  listeners.add(listener);
  return () => {
    listeners.delete(listener);
  };
}

/** The same rules the server applies, so an incomplete form never becomes a saved transfer. */
export function transferInputProblem(input: TransferDetails): 'validation.required' | 'accounts.transferSame' | 'accounts.transferFormat' | null {
  const amount = input.amount.trim();
  const date = input.date.trim();
  if (!input.fromAccountId || !input.toAccountId || !amount || !date) return 'validation.required';
  if (input.fromAccountId === input.toAccountId) return 'accounts.transferSame';
  if (!/^\d{1,12}(\.\d{1,2})?$/.test(amount) || Number(amount) <= 0 || !isCalendarDate(date)) return 'accounts.transferFormat';
  return null;
}

export async function loadSavedTransfer(): Promise<SavedTransfer> {
  const owner = currentOwner();
  const raw = await secureStore.get(owner.key);
  assertSameIdentity(owner.generation);
  if (raw === null) return { state: 'none' };
  const record = parseRecord(raw);
  const matches = record?.userId === owner.userId && record.companyId === owner.companyId && record.server === apiBaseUrl;
  return record && matches ? { state: 'pending', record } : { state: 'unreadable' };
}

export async function sendNewTransfer(input: TransferDetails): Promise<TransferOutcome> {
  const owner = currentOwner();
  const saved = await loadSavedTransfer().catch(() => notSaved());
  if (saved.state !== 'none') fail('transfer_pending', 'accounts.transferPendingExists');
  const now = Date.now();
  const record: PendingTransfer = {
    version: 1,
    userId: owner.userId,
    companyId: owner.companyId,
    server: apiBaseUrl,
    body: {
      amount: input.amount.trim(),
      client_uuid: newIdempotencyKey(),
      from_payment_account_id: Number(input.fromAccountId),
      to_payment_account_id: Number(input.toAccountId),
      transfer_date: input.date.trim(),
    },
    createdAt: now,
    lastSentAt: now,
  };
  await save(owner.key, record);
  if (!isCurrentGeneration(owner.generation) || isProtectedWorkPaused()) {
    // Nothing was sent, so there is nothing to recover.
    await forgetIfPossible(owner.key);
    throw identityChangedError();
  }
  return submit(owner, record, true);
}

/** Sends the saved bytes under the saved key. The server posts it once, returns the original, or refuses a cancelled key. */
export async function resendSavedTransfer(expected: PendingTransfer): Promise<TransferOutcome> {
  const { owner, record } = await requireSaved(expected);
  await assertNotWaiting(owner.key, record);
  const sending: PendingTransfer = { ...record, lastSentAt: Date.now(), retryWait: undefined };
  await save(owner.key, sending);
  assertSameIdentity(owner.generation);
  return submit(owner, sending, false);
}

/**
 * Reads only. A posted or cancelled transfer clears the record. Only the server's own "not found" counts
 * as not posted, and it does not rule out a request that is still travelling.
 */
export async function checkSavedTransfer(expected: PendingTransfer): Promise<TransferOutcome | 'not_found'> {
  const { owner, record } = await requireSaved(expected);
  await assertNotWaiting(owner.key, record);
  let status: Awaited<ReturnType<typeof queryStatus>> = 'unrecognised';
  try {
    status = await queryStatus(record);
  } catch (error) {
    rethrowIfSessionEnded(owner, error);
    await rememberWait(owner.key, record, asFailure(error));
    fail('transfer_check_failed', 'accounts.transferCheckFailed', waitReason(asFailure(error)));
  }
  if (status === 'not_found') return status;
  if (status === 'unrecognised') fail('transfer_check_failed', 'accounts.transferCheckFailed');
  await forgetIfPossible(owner.key);
  return status;
}

/** Asks the server to refuse this key for good. Only the server's answer removes the saved record. */
export async function discardSavedTransfer(expected: PendingTransfer): Promise<TransferOutcome> {
  const { owner, record } = await requireSaved(expected);
  await assertNotWaiting(owner.key, record);
  let state: TransferOutcome;
  try {
    const response = await api.request({ method: 'POST', path: `${PATH}/${record.body.client_uuid}/cancel` });
    state = readCancellation(response.data, record);
  } catch (error) {
    rethrowIfSessionEnded(owner, error);
    await rememberWait(owner.key, record, asFailure(error));
    fail('transfer_discard_failed', 'accounts.transferDiscardFailed', waitReason(asFailure(error)));
  }
  await forgetIfPossible(owner.key);
  return state;
}

export async function removeUnreadableTransfer(): Promise<void> {
  const owner = currentOwner();
  if ((await loadSavedTransfer()).state !== 'unreadable') fail('transfer_changed', 'accounts.transferChanged');
  await secureStore.remove(owner.key);
  notify();
}

type Owner = ReturnType<typeof currentOwner>;

function currentOwner() {
  const { userId, companyId, generation } = currentIdentity();
  if (userId === null || companyId === null || isProtectedWorkPaused()) throw identityChangedError();
  // One record per user, company and API server. SecureStore keys allow a limited character set.
  const server = apiBaseUrl.replace(/[^A-Za-z0-9_-]/g, '_');
  return { userId, companyId, generation, key: `tp.pendingTransfer.${userId}.${companyId}.${server}` };
}

function assertSameIdentity(generation: number): void {
  if (!isCurrentGeneration(generation) || isProtectedWorkPaused()) throw identityChangedError();
}

async function requireSaved(expected: PendingTransfer) {
  const owner = currentOwner();
  const saved = await loadSavedTransfer();
  if (saved.state !== 'pending' || saved.record.body.client_uuid !== expected.body.client_uuid) {
    notify();
    fail('transfer_changed', 'accounts.transferChanged');
  }
  return { owner, record: saved.record };
}

async function save(key: string, record: PendingTransfer): Promise<void> {
  try {
    await secureStore.set(key, JSON.stringify(record));
  } catch {
    notSaved();
  }
  notify();
}

/** A record that cannot be removed stays visible; checking its status later clears it. */
async function forgetIfPossible(key: string): Promise<void> {
  try {
    await secureStore.remove(key);
  } catch {
    return;
  }
  notify();
}

/**
 * Sends the saved request once and decides what its answer proves. The record is removed only for a
 * confirmed outcome, or on a first attempt the server could never accept. Nothing is sent again.
 */
async function submit(owner: Owner, record: PendingTransfer, firstAttempt: boolean): Promise<TransferOutcome> {
  try {
    await post(record);
  } catch (error) {
    rethrowIfSessionEnded(owner, error);
    const failure = asFailure(error);
    await rememberWait(owner.key, record, failure);
    if (failure.status === 409 && RECONCILABLE_CONFLICTS.includes(failure.code ?? '')) {
      const outcome = await reconcile(owner, record);
      if (outcome) {
        await forgetIfPossible(owner.key);
        return outcome;
      }
    }
    if (firstAttempt && provesNeverPosts(failure)) {
      await forgetIfPossible(owner.key);
      throw error;
    }
    fail('transfer_unconfirmed', 'accounts.transferUnconfirmed', waitReason(failure) ?? rejectionReason(failure));
  }
  await forgetIfPossible(owner.key);
  return 'posted';
}

async function post(record: PendingTransfer): Promise<void> {
  const response = await api.request({ method: 'POST', path: PATH, body: record.body, idempotencyKey: record.body.client_uuid });
  if (!isSameTransfer(response.data, record)) throw new Error('unrecognised_transfer_response');
}

/** What the server holds for this exact key. Only its own answers are recognised. */
async function queryStatus(record: PendingTransfer): Promise<TransferOutcome | 'not_found' | 'unrecognised'> {
  try {
    const response = await api.request({ method: 'GET', path: `${PATH}/${record.body.client_uuid}` });
    return isSameTransfer(response.data, record) ? 'posted' : 'unrecognised';
  } catch (error) {
    const failure = asFailure(error);
    if (failure.status === 409 && failure.code === 'transfer_cancelled') return 'cancelled';
    if (failure.status === 404 && failure.code === 'transfer_not_found') return 'not_found';
    throw error;
  }
}

/** After a conflict, a read for this key settles it. Anything short of a confirmed outcome keeps the record. */
async function reconcile(owner: Owner, record: PendingTransfer): Promise<TransferOutcome | undefined> {
  try {
    const status = await queryStatus(record);
    return status === 'posted' || status === 'cancelled' ? status : undefined;
  } catch (error) {
    rethrowIfSessionEnded(owner, error);
    await rememberWait(owner.key, record, asFailure(error));
    return undefined;
  }
}

/**
 * True only for a rejection that the same bytes would receive on every delivery. An answer that depends
 * on sign-in, permission, rate, account or period state may differ for another delivery of this key.
 */
function provesNeverPosts(failure: Failure): boolean {
  if (failure.status !== 422) return false;
  if (CONTENT_REJECTIONS.includes(failure.code ?? '')) return true;
  const fields = Object.keys(failure.fieldErrors ?? {});
  return failure.code === 'validation' && fields.length > 0 && fields.every((field) => REQUEST_FIELDS.includes(field));
}

/** An ended or changed session keeps the record and passes the error on, so sign-in recovery can run. */
function rethrowIfSessionEnded(owner: Owner, error: unknown): void {
  if (!isCurrentGeneration(owner.generation) || shouldEndSession(asFailure(error) as ClassifiedError)) throw error;
}

function asFailure(error: unknown): Failure {
  return typeof error === 'object' && error !== null ? (error as Failure) : {};
}

function rejectionReason(failure: Failure): string | undefined {
  const { status } = failure;
  return status && status >= 400 && status < 500 && status !== 408 ? failure.message : undefined;
}

function waitReason(failure: Failure): string | undefined {
  const seconds = failure.retryAfterSeconds;
  return seconds ? i18n.t('accounts.transferWait', { seconds }) : undefined;
}

/** Keeps the server's whole Retry-After with the record, so it still applies after a restart. */
async function rememberWait(key: string, record: PendingTransfer, failure: Failure): Promise<void> {
  if (!failure.retryAfterSeconds) return;
  const length = failure.retryAfterSeconds * 1000;
  waitsThisRun.set(record.body.client_uuid, performance.now() + length);
  const from = Date.now();
  try {
    await secureStore.set(key, JSON.stringify({ ...record, retryWait: { from, until: from + length } }));
  } catch {
    return;
  }
  notify();
}

/** Refuses until both clocks show the wait is over, so neither can allow a request early on its own. */
async function assertNotWaiting(key: string, record: PendingTransfer): Promise<void> {
  const thisRun = (waitsThisRun.get(record.body.client_uuid) ?? 0) - performance.now();
  const remaining = Math.max(await savedWaitLeft(key, record), thisRun);
  if (remaining > 0) {
    throw conflict('transfer_wait', i18n.t('accounts.transferWait', { seconds: Math.ceil(remaining / 1000) }));
  }
}

/**
 * Time left by the device clock. If the clock was set back past the start of the wait, the elapsed time
 * is unknown, so the server's whole wait starts again from now: never shorter, and never longer than that.
 */
async function savedWaitLeft(key: string, record: PendingTransfer): Promise<number> {
  const wait = record.retryWait;
  if (!wait) return 0;
  const now = Date.now();
  if (now >= wait.from) return wait.until - now;
  const length = wait.until - wait.from;
  // If this cannot be saved, the next attempt starts the wait again.
  await secureStore.set(key, JSON.stringify({ ...record, retryWait: { from: now, until: now + length } })).catch(() => undefined);
  return length;
}

/** The answer must describe this key and these terms. A success status alone confirms nothing. */
function isSameTransfer(data: unknown, record: PendingTransfer): boolean {
  const transfer = (data as { transfer?: Record<string, unknown> } | null)?.transfer;
  const { body } = record;
  const amount = canonicalAmount(transfer?.amount);
  return Boolean(transfer)
    && isSameKey(transfer?.client_uuid, record)
    && transfer?.company_id === record.companyId
    && transfer.from_payment_account_id === body.from_payment_account_id
    && transfer.to_payment_account_id === body.to_payment_account_id
    && amount !== null && amount === canonicalAmount(body.amount)
    // The API serialises the date as midnight UTC.
    && typeof transfer.transfer_date === 'string' && transfer.transfer_date.slice(0, 10) === body.transfer_date;
}

function canonicalAmount(value: unknown): string | null {
  const parts = typeof value === 'string' ? /^(\d+)(?:\.(\d{1,2}))?$/.exec(value) : null;
  return parts ? `${parts[1].replace(/^0+(?=\d)/, '')}.${(parts[2] ?? '').padEnd(2, '0')}` : null;
}

function readCancellation(data: unknown, record: PendingTransfer): TransferOutcome {
  const answer = data as { state?: unknown; client_uuid?: unknown } | null;
  if (answer?.state === 'posted' && isSameTransfer(data, record)) return 'posted';
  if (answer?.state === 'cancelled' && isSameKey(answer.client_uuid, record)) return 'cancelled';
  throw new Error('unrecognised_cancellation_response');
}

function isSameKey(value: unknown, record: PendingTransfer): boolean {
  return typeof value === 'string' && value.toLowerCase() === record.body.client_uuid.toLowerCase();
}

function parseRecord(raw: string): PendingTransfer | null {
  try {
    const value = JSON.parse(raw) as PendingTransfer | null;
    const body = value?.body;
    const valid = value?.version === 1
      && typeof value.userId === 'number' && typeof value.companyId === 'number' && typeof value.server === 'string'
      && typeof value.createdAt === 'number' && typeof value.lastSentAt === 'number'
      && (value.retryWait === undefined
        || (typeof value.retryWait?.from === 'number' && typeof value.retryWait.until === 'number'))
      && typeof body?.client_uuid === 'string' && typeof body.amount === 'string' && typeof body.transfer_date === 'string'
      && typeof body.from_payment_account_id === 'number' && typeof body.to_payment_account_id === 'number';
    return valid ? value : null;
  } catch {
    return null;
  }
}

function isCalendarDate(value: string): boolean {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
  const parsed = new Date(`${value}T00:00:00Z`);
  return !Number.isNaN(parsed.getTime()) && parsed.toISOString().startsWith(value);
}

function notify(): void {
  for (const listener of listeners) listener();
}

function fail(code: string, messageKey: string, detail?: string): never {
  const message = i18n.t(messageKey);
  throw conflict(code, detail ? `${message} ${detail}` : message);
}

/** The shape the mutation guard shows to the user. */
function conflict(code: string, message: string) {
  return { kind: 'conflict', status: 409, code, message, fieldErrors: {}, requestId: null };
}

function notSaved(): never {
  return fail('transfer_not_saved', 'accounts.transferNotSaved');
}
