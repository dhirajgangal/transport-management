/**
 * A transfer is saved in secure storage before it is sent, so an unconfirmed result survives a restart,
 * logout or company switch (ADR-056). Every request made here is a user action. Android's network layer
 * can still redeliver one unchanged; the server's key makes that harmless.
 * Discarding asks the server to cancel the key, so a request still travelling can never post (ADR-057).
 * Party receipts and pump payments are saved and resolved the same way; `FLOWS` holds the differences.
 */
import { shouldEndSession, type ClassifiedError } from '@/api/errors';
import { api } from '@/api/runtime';
import { apiBaseUrl } from '@/config/env';
import i18n from '@/i18n';
import { secureStore } from '@/security/secureStore';
import { currentIdentity, identityChangedError, isCurrentGeneration, isProtectedWorkPaused } from '@/session/identityBoundary';
import { newIdempotencyKey } from '@/session/operationIntent';
import { allocationDecision } from './contract';

export type PendingKind = 'transfer' | 'receipt' | 'payment' | 'recharge';

type Flow = {
  path: string;
  /** The key of the document in the server's answers. */
  resource: string;
  storage: string;
  text: 'accounts.transfer' | 'accounts.settlement';
  cancelled: string;
  notFound: string;
  /** Rejections the server decides from the request's own content. */
  contentRejections: string[];
  /** Numeric ids that the answer must repeat. */
  ids: string[];
  date: string;
};

export const FLOWS: Record<PendingKind, Flow> = {
  transfer: {
    path: '/accounting/payment-account-transfers', resource: 'transfer', storage: 'tp.pendingTransfer',
    text: 'accounts.transfer', cancelled: 'transfer_cancelled', notFound: 'transfer_not_found',
    contentRejections: ['same_payment_account', 'invalid_transfer_amount'],
    ids: ['from_payment_account_id', 'to_payment_account_id'], date: 'transfer_date',
  },
  receipt: {
    path: '/accounting/party-receipts', resource: 'party_receipt', storage: 'tp.pendingReceipt',
    text: 'accounts.settlement', cancelled: 'posting_cancelled', notFound: 'posting_not_found',
    contentRejections: ['invalid_receipt_amount', 'invalid_allocation_amount', 'allocation_exceeds_receipt'],
    ids: ['party_id', 'payment_account_id'], date: 'receipt_date',
  },
  payment: {
    path: '/accounting/pump-payments', resource: 'pump_payment', storage: 'tp.pendingPayment',
    text: 'accounts.settlement', cancelled: 'posting_cancelled', notFound: 'posting_not_found',
    contentRejections: ['invalid_payment_amount', 'invalid_allocation_amount', 'allocation_exceeds_payment'],
    ids: ['fuel_pump_id', 'payment_account_id'], date: 'payment_date',
  },
  recharge: {
    // `:wallet` is the saved record's wallet, so a resend cannot reach a different one.
    path: '/accounting/fastag-accounts/:wallet/recharges', resource: 'fastag_transaction', storage: 'tp.pendingRecharge',
    text: 'accounts.settlement', cancelled: 'posting_cancelled', notFound: 'posting_not_found',
    contentRejections: [],
    ids: ['fastag_account_id', 'payment_account_id'], date: 'transaction_date',
  },
};

/** Conflicts that mean something already holds this key, so the server is asked what. */
const RECONCILABLE_CONFLICTS = ['transfer_cancelled', 'posting_cancelled', 'idempotency_conflict', 'source_posting_conflict'];

export type TransferOutcome = 'posted' | 'cancelled';

type Failure = Partial<ClassifiedError>;

export type TransferDetails = { fromAccountId: string; toAccountId: string; amount: string; date: string };

export type SettlementDetails = {
  kind: 'receipt' | 'payment';
  partyId: string; pumpId: string; paymentAccountId: string;
  allocationId: string; allocationAmount: string; amount: string; date: string;
  paymentMethod?: string; reference?: string;
};

export type RechargeDetails = { walletId: string; paymentAccountId: string; amount: string; date: string };

export type PendingBody = {
  amount: string;
  client_uuid: string;
  from_payment_account_id?: number;
  to_payment_account_id?: number;
  transfer_date?: string;
  party_id?: number;
  fuel_pump_id?: number;
  payment_account_id?: number;
  receipt_date?: string;
  payment_date?: string;
  fastag_account_id?: number;
  transaction_date?: string;
  payment_method?: string;
  transaction_reference?: string;
  allocations?: { receivable_id?: number; payable_id?: number; amount: string }[];
};

export type PendingTransfer = {
  version: 1;
  /** Absent on a transfer, so records saved by earlier builds still read. */
  kind?: PendingKind;
  userId: number;
  companyId: number;
  server: string;
  body: PendingBody;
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

/** An amount the server accepts: unsigned, up to 2 decimals, above zero. */
function isAmount(value: string): boolean {
  return /^\d{1,12}(\.\d{1,2})?$/.test(value) && Number(value) > 0;
}

export function settlementInputProblem(input: SettlementDetails): 'validation.required' | 'accounts.transferFormat' | 'accounts.allocationIncomplete' | null {
  const amount = input.amount.trim();
  const date = input.date.trim();
  const subject = input.kind === 'receipt' ? input.partyId : input.pumpId;
  if (!subject || !input.paymentAccountId || !amount || !date) return 'validation.required';
  const allocation = allocationDecision(input.allocationId, input.allocationAmount);
  if (allocation.status === 'incomplete') return 'accounts.allocationIncomplete';
  if (!isAmount(amount) || !isCalendarDate(date)) return 'accounts.transferFormat';
  if (allocation.status === 'include' && (!/^\d+$/.test(allocation.id) || !isAmount(allocation.amount))) return 'accounts.transferFormat';
  return null;
}

export async function loadSavedTransfer(kind: PendingKind = 'transfer'): Promise<SavedTransfer> {
  const owner = currentOwner(kind);
  const raw = await secureStore.get(owner.key);
  assertSameIdentity(owner.generation);
  if (raw === null) return { state: 'none' };
  const record = parseRecord(raw);
  const matches = (record?.kind ?? 'transfer') === kind && record?.userId === owner.userId && record.companyId === owner.companyId && record.server === apiBaseUrl;
  return record && matches ? { state: 'pending', record } : { state: 'unreadable' };
}

export async function sendNewTransfer(input: TransferDetails): Promise<TransferOutcome> {
  return sendNew('transfer', (clientUuid) => ({
    amount: input.amount.trim(),
    client_uuid: clientUuid,
    from_payment_account_id: Number(input.fromAccountId),
    to_payment_account_id: Number(input.toAccountId),
    transfer_date: input.date.trim(),
  }));
}

export async function sendNewSettlement(input: SettlementDetails): Promise<TransferOutcome> {
  const receipt = input.kind === 'receipt';
  const allocation = allocationDecision(input.allocationId, input.allocationAmount);
  return sendNew(input.kind, (clientUuid) => ({
    amount: input.amount.trim(),
    client_uuid: clientUuid,
    ...(receipt
      ? { party_id: Number(input.partyId), receipt_date: input.date.trim() }
      : { fuel_pump_id: Number(input.pumpId), payment_date: input.date.trim() }),
    payment_account_id: Number(input.paymentAccountId),
    ...(input.paymentMethod?.trim() ? { payment_method: input.paymentMethod.trim() } : {}),
    ...(input.reference?.trim() ? { transaction_reference: input.reference.trim() } : {}),
    ...(allocation.status === 'include'
      ? { allocations: [{ [receipt ? 'receivable_id' : 'payable_id']: Number(allocation.id), amount: allocation.amount }] }
      : {}),
  }));
}

export function rechargeInputProblem(input: RechargeDetails): 'validation.required' | 'accounts.transferFormat' | null {
  const amount = input.amount.trim();
  const date = input.date.trim();
  if (!input.walletId || !input.paymentAccountId || !amount || !date) return 'validation.required';
  return isAmount(amount) && isCalendarDate(date) ? null : 'accounts.transferFormat';
}

export async function sendNewRecharge(input: RechargeDetails): Promise<TransferOutcome> {
  return sendNew('recharge', (clientUuid) => ({
    amount: input.amount.trim(),
    client_uuid: clientUuid,
    fastag_account_id: Number(input.walletId),
    payment_account_id: Number(input.paymentAccountId),
    transaction_date: input.date.trim(),
  }));
}

async function sendNew(kind: PendingKind, body: (clientUuid: string) => PendingBody): Promise<TransferOutcome> {
  const owner = currentOwner(kind);
  const saved = await loadSavedTransfer(kind).catch(() => notSaved(kind));
  if (saved.state !== 'none') fail(`${kind}_pending`.replace(/^(receipt|payment|recharge)/, 'settlement'), `${FLOWS[kind].text}PendingExists`);
  const now = Date.now();
  const record: PendingTransfer = {
    version: 1,
    ...(kind === 'transfer' ? {} : { kind }),
    userId: owner.userId,
    companyId: owner.companyId,
    server: apiBaseUrl,
    body: body(newIdempotencyKey()),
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
    fail(codeFor(expected, 'check_failed'), `${flowOf(expected).text}CheckFailed`, waitReason(asFailure(error)));
  }
  if (status === 'not_found') return status;
  if (status === 'unrecognised') fail(codeFor(expected, 'check_failed'), `${flowOf(expected).text}CheckFailed`);
  await forgetIfPossible(owner.key);
  return status;
}

/** Asks the server to refuse this key for good. Only the server's answer removes the saved record. */
export async function discardSavedTransfer(expected: PendingTransfer): Promise<TransferOutcome> {
  const { owner, record } = await requireSaved(expected);
  await assertNotWaiting(owner.key, record);
  let state: TransferOutcome;
  try {
    const response = await api.request({ method: 'POST', path: `${pathOf(record)}/${record.body.client_uuid}/cancel` });
    state = readCancellation(response.data, record);
  } catch (error) {
    rethrowIfSessionEnded(owner, error);
    await rememberWait(owner.key, record, asFailure(error));
    fail(codeFor(record, 'discard_failed'), `${flowOf(record).text}DiscardFailed`, waitReason(asFailure(error)));
  }
  await forgetIfPossible(owner.key);
  return state;
}

export async function removeUnreadableTransfer(kind: PendingKind = 'transfer'): Promise<void> {
  const owner = currentOwner(kind);
  if ((await loadSavedTransfer(kind)).state !== 'unreadable') {
    fail(kind === 'transfer' ? 'transfer_changed' : 'settlement_changed', `${FLOWS[kind].text}Changed`);
  }
  await secureStore.remove(owner.key);
  notify();
}

type Owner = ReturnType<typeof currentOwner>;

function currentOwner(kind: PendingKind) {
  const { userId, companyId, generation } = currentIdentity();
  if (userId === null || companyId === null || isProtectedWorkPaused()) throw identityChangedError();
  // One record per user, company and API server. SecureStore keys allow a limited character set.
  const server = apiBaseUrl.replace(/[^A-Za-z0-9_-]/g, '_');
  return { userId, companyId, generation, key: `${FLOWS[kind].storage}.${userId}.${companyId}.${server}` };
}

function assertSameIdentity(generation: number): void {
  if (!isCurrentGeneration(generation) || isProtectedWorkPaused()) throw identityChangedError();
}

async function requireSaved(expected: PendingTransfer) {
  const kind = expected.kind ?? 'transfer';
  const owner = currentOwner(kind);
  const saved = await loadSavedTransfer(kind);
  if (saved.state !== 'pending' || saved.record.body.client_uuid !== expected.body.client_uuid) {
    notify();
    fail(codeFor(expected, 'changed'), `${flowOf(expected).text}Changed`);
  }
  return { owner, record: saved.record };
}

async function save(key: string, record: PendingTransfer): Promise<void> {
  try {
    await secureStore.set(key, JSON.stringify(record));
  } catch {
    notSaved(record.kind ?? 'transfer');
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
    if (firstAttempt && provesNeverPosts(failure, record)) {
      await forgetIfPossible(owner.key);
      throw error;
    }
    fail(codeFor(record, 'unconfirmed'), `${flowOf(record).text}Unconfirmed`, waitReason(failure) ?? rejectionReason(failure));
  }
  await forgetIfPossible(owner.key);
  return 'posted';
}

async function post(record: PendingTransfer): Promise<void> {
  const response = await api.request({ method: 'POST', path: pathOf(record), body: record.body, idempotencyKey: record.body.client_uuid });
  if (!isSameTransfer(response.data, record)) throw new Error('unrecognised_transfer_response');
}

/** What the server holds for this exact key. Only its own answers are recognised. */
async function queryStatus(record: PendingTransfer): Promise<TransferOutcome | 'not_found' | 'unrecognised'> {
  try {
    const response = await api.request({ method: 'GET', path: `${pathOf(record)}/${record.body.client_uuid}` });
    return isSameTransfer(response.data, record) ? 'posted' : 'unrecognised';
  } catch (error) {
    const failure = asFailure(error);
    if (failure.status === 409 && failure.code === flowOf(record).cancelled) return 'cancelled';
    if (failure.status === 404 && failure.code === flowOf(record).notFound) return 'not_found';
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
function provesNeverPosts(failure: Failure, record: PendingTransfer): boolean {
  if (failure.status !== 422) return false;
  if (flowOf(record).contentRejections.includes(failure.code ?? '')) return true;
  const fields = Object.keys(failure.fieldErrors ?? {});
  const sent = Object.keys(record.body);
  return failure.code === 'validation' && fields.length > 0 && fields.every((field) => sent.includes(field.split('.')[0]));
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
  const flow = flowOf(record);
  const document = (data as Record<string, Record<string, unknown> | undefined> | null)?.[flow.resource];
  const body = record.body as unknown as Record<string, unknown>;
  const amount = canonicalAmount(document?.amount);
  const date = document?.[flow.date];
  return Boolean(document)
    && isSameKey(document?.client_uuid, record)
    && document?.company_id === record.companyId
    && flow.ids.every((field) => document?.[field] === body[field])
    && amount !== null && amount === canonicalAmount(body.amount)
    // The API serialises the date as midnight UTC.
    && typeof date === 'string' && date.slice(0, 10) === body[flow.date];
}

function flowOf(record: PendingTransfer): Flow {
  return FLOWS[record.kind ?? 'transfer'];
}

function pathOf(record: PendingTransfer): string {
  return flowOf(record).path.replace(':wallet', String(record.body.fastag_account_id));
}

function codeFor(record: PendingTransfer, event: string): string {
  return `${(record.kind ?? 'transfer') === 'transfer' ? 'transfer' : 'settlement'}_${event}`;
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
      && typeof body?.client_uuid === 'string' && typeof body.amount === 'string'
      && Boolean(FLOWS[value.kind ?? 'transfer'])
      && typeof body[FLOWS[value.kind ?? 'transfer'].date as 'transfer_date'] === 'string'
      && FLOWS[value.kind ?? 'transfer'].ids.every((field) => typeof body[field as 'party_id'] === 'number');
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

function notSaved(kind: PendingKind): never {
  return fail(kind === 'transfer' ? 'transfer_not_saved' : 'settlement_not_saved', `${FLOWS[kind].text}NotSaved`);
}
