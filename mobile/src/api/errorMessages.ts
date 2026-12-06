import i18n from '@/i18n';

/** Server codes that have their own wording. Anything else falls back to the kind of failure. */
const CODE_KEYS = {
  mfa_required: 'mfa',
  mfa_setup_required: 'mfa',
  mfa_verification_required: 'mfa',
  recovery_code_invalid: 'recoveryCode',
  trip_not_active: 'tripNotActive',
  stop_not_arrived: 'stopNotArrived',
  expense_locked: 'expenseLocked',
  expense_decided: 'expenseDecided',
  settlement_posted: 'alreadyPosted',
  posting_cancelled: 'postingCancelled',
  already_linked: 'alreadyLinked',
  membership_exists: 'alreadyLinked',
  assignment_conflict: 'assignmentConflict',
  rate_conflict: 'changedElsewhere',
  restore_conflict: 'changedElsewhere',
  invalid_state: 'invalidState',
  last_owner: 'lastOwner',
  payment_account_required: 'paymentAccount',
  ineligible_ledger_account: 'ledgerAccount',
  closing_policy_blocked: 'closingBlocked',
  import_financial_posting_blocked: 'importBlocked',
  partnership_invalid: 'partnership',
  export_unavailable: 'exportUnavailable',
  tenant_required: 'chooseCompany',
  tenant_context_required: 'chooseCompany',
} as const;

const KIND_KEYS = {
  unauthenticated: 'unauthenticated',
  account_inactive: 'inactive',
  forbidden: 'forbidden',
  not_found: 'notFound',
  conflict: 'conflict',
  validation: 'validation',
  rate_limited: 'rateLimited',
  subscription: 'unknown',
  server: 'server',
  offline: 'offline',
  network: 'network',
  timeout: 'timeout',
  cancelled: 'cancelled',
  config: 'config',
} as const;

type Kind = keyof typeof KIND_KEYS;

/** Text that describes the server's insides rather than what the person can do. */
const TECHNICAL = /SQLSTATE|Exception\b|Stack trace|\.php\b|\\[A-Z][a-z]+\\|<\/?[a-z]+[\s>]|No query results|route .+ could not be found|method is not supported|^Server Error\b/i;

function english(): boolean {
  return !i18n.language || i18n.language.startsWith('en');
}

/**
 * The one message a screen may show. English keeps the server's own wording for refusals it
 * wrote for people; other languages, server faults and technical text use our translations.
 */
export function errorMessage(kind: Kind, code: string, status: number | null, serverMessage?: unknown): string {
  const fault = status !== null && status >= 500;
  if (!fault && english() && typeof serverMessage === 'string' && serverMessage && !TECHNICAL.test(serverMessage)) {
    return serverMessage;
  }
  const own = !fault && code in CODE_KEYS ? CODE_KEYS[code as keyof typeof CODE_KEYS] : undefined;
  if (own) return i18n.t(`apiError.${own}` as const);
  // A 4xx with no known meaning is not a server fault.
  const unexplained = kind === 'server' && !fault;
  return i18n.t(`apiError.${unexplained ? 'unknown' : KIND_KEYS[kind]}` as const);
}

/** Field names are kept, so forms still mark the right box. Only the wording changes. */
export function localizeFieldErrors(errors: Record<string, string[]>): Record<string, string[]> {
  return Object.fromEntries(
    Object.entries(errors).map(([field, list]) => [
      field,
      list.map((text) => {
        if (english() && !TECHNICAL.test(text)) return text;
        if (field === 'login') return i18n.t('auth.invalid');
        if (/\brequired\b/i.test(text)) return i18n.t('apiError.fieldRequired');
        if (/already|has been taken/i.test(text)) return i18n.t('apiError.fieldTaken');
        return i18n.t('apiError.fieldInvalid');
      }),
    ]),
  );
}
