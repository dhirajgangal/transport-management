import { errorMessage, localizeFieldErrors } from '@/api/errorMessages';
import i18n from '@/i18n';
export type ErrorKind =
  | 'unauthenticated'
  | 'account_inactive'
  | 'forbidden'
  | 'not_found'
  | 'conflict'
  | 'validation'
  | 'rate_limited'
  | 'subscription'
  | 'server'
  | 'offline'
  | 'network'
  | 'timeout'
  | 'cancelled'
  | 'config';

export type ClassifiedError = {
  kind: ErrorKind;
  status: number | null;
  code: string;
  message: string;
  fieldErrors: Record<string, string[]>;
  requestId: string | null;
  /** From a Retry-After header on a 429 or 503. */
  retryAfterSeconds?: number;
};

/** Longer than any real wait, and still exact when added to a timestamp. */
const LARGEST_WAIT_SECONDS = 1e12;

/** Retry-After is either a number of seconds or an HTTP date. Anything else is ignored. */
export function parseRetryAfter(
  value: string | null | undefined,
  serverDate?: string | null,
  now = Date.now(),
): number | undefined {
  const text = value?.trim() ?? '';
  // A header sent twice arrives as "120, 60". The longest wait applies.
  if (/^\d+(\s*,\s*\d+)*$/.test(text)) {
    const longest = Math.min(Math.max(...text.split(',').map(Number)), LARGEST_WAIT_SECONDS);
    return longest > 0 ? longest : undefined;
  }
  if (!/^[A-Za-z]{3}, /.test(text)) return undefined;
  // A date is measured from the server's own Date header when there is one: the device clock may be ahead.
  const sentAt = Date.parse(serverDate ?? '');
  const seconds = Math.ceil((Date.parse(text) - (Number.isNaN(sentAt) ? now : sentAt)) / 1000);
  return seconds > 0 ? seconds : undefined;
}

const SUBSCRIPTION_CODES = new Set([
  'subscription_feature_denied',
  'subscription_inactive',
  'subscription_missing',
  'subscription_quota_exceeded',
  'saas_feature_unavailable',
  'saas_feature_not_operational',
]);

/** The plan does not include it: a locked state, never a failure to retry. */
export function isFeatureRefusal(error: unknown): boolean {
  const code = (error as { code?: unknown } | null | undefined)?.code;
  return typeof code === 'string' && (code === 'subscription_feature_denied' || code.startsWith('saas_feature'));
}

export function isSubscriptionCode(code: string): boolean {
  return SUBSCRIPTION_CODES.has(code) || code.startsWith('subscription_');
}

function subscriptionMessage(code: string) {
  if (code === 'subscription_quota_exceeded') return 'saas.limitReached' as const;
  if (code === 'subscription_feature_denied' || code.startsWith('saas_feature')) return 'saas.featureLocked' as const;
  if (code === 'subscription_trial_already_consumed') return 'saas.trialUsed' as const;
  if (['subscription_inactive', 'subscription_missing', 'subscription_expired', 'subscription_trial_expired', 'subscription_suspended', 'subscription_cancelled', 'subscription_past_due', 'subscription_pending_payment'].includes(code)) return 'saas.inactive' as const;
  return 'saas.requestRefused' as const;
}

export function shouldEndSession(error: ClassifiedError): boolean {
  return error.kind === 'unauthenticated' || error.kind === 'account_inactive';
}

type ErrorBody = {
  success?: boolean;
  message?: string;
  errors?: Record<string, string[]>;
  error?: {
    code?: string;
    message?: string;
    details?: unknown;
  };
};

export function classifyHttpError(input: {
  status: number | null;
  body: unknown;
  networkFailure?: boolean;
  timedOut?: boolean;
  aborted?: boolean;
  deviceOnline?: boolean;
  requestId?: string | null;
}): ClassifiedError {
  const requestId = input.requestId ?? null;
  if (input.aborted) {
    return {
      kind: 'cancelled',
      status: input.status,
      code: 'cancelled',
      message: errorMessage('cancelled', 'cancelled', null, 'Request cancelled.'),
      fieldErrors: {},
      requestId,
    };
  }
  if (input.timedOut) {
    return {
      kind: 'timeout',
      status: input.status,
      code: 'timeout',
      message: errorMessage('timeout', 'timeout', null, 'Request timed out.'),
      fieldErrors: {},
      requestId,
    };
  }
  if (input.networkFailure || input.status === null) {
    return {
      kind: input.deviceOnline === false ? 'offline' : 'network',
      status: null,
      code: input.deviceOnline === false ? 'offline' : 'network',
      message: errorMessage(input.deviceOnline === false ? 'offline' : 'network', '', null, 'Network request failed.'),
      fieldErrors: {},
      requestId,
    };
  }

  const body = isRecord(input.body) ? (input.body as ErrorBody) : {};
  const code = body.error?.code ?? '';
  const fieldErrors = localizeFieldErrors({
    ...normalizeDetails(body.error?.details),
    ...normalizeFieldErrors(body.errors),
  }, code);
  const status = input.status;
  const serverMessage = body.error?.message ?? body.message;
  const say = (kind: ErrorKind) => errorMessage(kind, code, status, serverMessage);

  if (input.status === 401 || code === 'unauthenticated') {
    return { kind: 'unauthenticated', status: input.status, code: code || 'unauthenticated', message: say('unauthenticated'), fieldErrors, requestId };
  }
  if (code === 'account_inactive') {
    return { kind: 'account_inactive', status: input.status, code, message: say('account_inactive'), fieldErrors, requestId };
  }
  if (isSubscriptionCode(code)) {
    // Say it in the reader's language: every form shows this message as it is.
    return { kind: 'subscription', status: input.status, code, message: i18n.t(subscriptionMessage(code)), fieldErrors, requestId };
  }
  if (input.status === 403) {
    return { kind: 'forbidden', status: input.status, code: code || 'forbidden', message: say('forbidden'), fieldErrors, requestId };
  }
  if (input.status === 404) {
    return { kind: 'not_found', status: input.status, code: code || 'not_found', message: say('not_found'), fieldErrors, requestId };
  }
  if (input.status === 409) {
    return { kind: 'conflict', status: input.status, code: code || 'conflict', message: say('conflict'), fieldErrors, requestId };
  }
  if (input.status === 422) {
    return { kind: 'validation', status: input.status, code: code || 'validation', message: say('validation'), fieldErrors, requestId };
  }
  if (input.status === 429) {
    return { kind: 'rate_limited', status: input.status, code: code || 'rate_limited', message: say('rate_limited'), fieldErrors, requestId };
  }
  if (input.status >= 500) {
    return { kind: 'server', status: input.status, code: code || 'server', message: say('server'), fieldErrors, requestId };
  }
  return { kind: 'server', status: input.status, code: code || 'request_failed', message: say('server'), fieldErrors, requestId };
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null;
}

function normalizeFieldErrors(errors: Record<string, string[]> | undefined): Record<string, string[]> {
  if (!errors) {
    return {};
  }
  const result: Record<string, string[]> = {};
  for (const [key, value] of Object.entries(errors)) {
    if (Array.isArray(value)) {
      result[key] = value.filter((item) => typeof item === 'string');
    }
  }
  return result;
}

function normalizeDetails(details: unknown): Record<string, string[]> {
  if (typeof details !== 'object' || details === null) {
    return {};
  }
  const result: Record<string, string[]> = {};
  for (const [key, value] of Object.entries(details)) {
    if (typeof value === 'string') {
      result[key] = [value];
    } else if (Array.isArray(value)) {
      result[key] = value.filter((item) => typeof item === 'string');
    }
  }
  return result;
}
