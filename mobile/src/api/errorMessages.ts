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
  diesel_posted: 'dieselPosted',
  diesel_verified: 'dieselVerified',
  odometer_too_low: 'odometerLow',
  odometer_too_high: 'odometerHigh',
  rate_missing: 'rateMissing',
  rate_reason_required: 'rateReason',
  expense_decided: 'expenseDecided',
  pin_invalid: 'pinInvalid',
  pin_locked: 'pinLocked',
  pin_weak: 'pinWeak',
  pin_needs_mobile: 'pinNeedsMobile',
  password_invalid: 'passwordInvalid',
  mobile_in_use: 'ownerNumberUsed',
  pin_already_set: 'pinRequired',
  temporary_pin_expired: 'temporaryExpired',
  pin_change_required: 'pinChangeRequired',
  pin_not_allowed: 'pinNotAllowed',
  pin_required: 'pinRequired',
  pin_length: 'pinLength',
  current_pin_invalid: 'currentPin',
  code_invalid: 'codeInvalid',
  code_limit: 'codeLimit',
  mail_not_configured: 'mailNotReady',
  mail_failed: 'mailNotReady',
  device_check_unavailable: 'deviceCheck',
  owner_identity_in_use: 'ownerNumberUsed',
  owner_needs_email: 'ownerNeedsEmail',
  partner_identity_conflict: 'partnerOtherAccount',
  partner_member_other_role: 'partnerOtherRole',
  partner_already_linked: 'alreadyLinked',
  partner_identity_is_login: 'partnerLoginDetails',
  partner_has_access: 'partnerHasAccess',
  email_in_use: 'emailUsed',
  email_already_verified: 'emailUsed',
  membership_inactive: 'memberInactive',
  settlement_posted: 'alreadyPosted',
  posting_cancelled: 'postingCancelled',
  already_linked: 'alreadyLinked',
  membership_exists: 'alreadyLinked',
  assignment_conflict: 'assignmentConflict',
  driver_not_linked: 'driverNotLinked',
  vehicle_inactive: 'vehicleInactive',
  driver_inactive: 'driverInactive',
  choice_missing: 'choiceMissing',
  correction_reason_required: 'correctionReason',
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
  // "Email is not set up" is a 503 the person can act on, so it keeps its own wording.
  const own = (!fault || code.startsWith('mail_')) && code in CODE_KEYS ? CODE_KEYS[code as keyof typeof CODE_KEYS] : undefined;
  if (own) return i18n.t(`apiError.${own}` as const);
  // A 4xx with no known meaning is not a server fault.
  const unexplained = kind === 'server' && !fault;
  return i18n.t(`apiError.${unexplained ? 'unknown' : KIND_KEYS[kind]}` as const);
}

/** Refusals whose reason is the code itself, said the same way under the field in every language. */
const FIELD_CODES = ['driver_not_linked', 'assignment_conflict', 'vehicle_inactive', 'driver_inactive', 'choice_missing', 'correction_reason_required'] as const;
const NUMBER_FIELD = /amount|rate|quantity|litres|odometer|distance|weight/;

/** Field names are kept, so forms still mark the right box. Only the wording changes. */
export function localizeFieldErrors(errors: Record<string, string[]>, code = ''): Record<string, string[]> {
  return Object.fromEntries(
    Object.entries(errors).map(([field, list]) => [
      field,
      list.map((text) => {
        const named = FIELD_CODES.find((item) => item === code);
        if (named) return i18n.t(`apiError.${CODE_KEYS[named]}` as const);
        if (code === 'freight_inputs_missing') return i18n.t('apiError.fieldRequired');
        // "The freight amount field format is invalid" says nothing about what to type.
        if (NUMBER_FIELD.test(field) && /decimal places/i.test(text)) return i18n.t('apiError.fieldDecimals');
        if (NUMBER_FIELD.test(field) && /format is invalid|must be a number/i.test(text)) return i18n.t('apiError.fieldNumber');
        if (english() && !TECHNICAL.test(text)) return text;
        if (field === 'login') return i18n.t('auth.invalid');
        if (/\brequired\b/i.test(text)) return i18n.t('apiError.fieldRequired');
        if (/already|has been taken/i.test(text)) return i18n.t('apiError.fieldTaken');
        return i18n.t('apiError.fieldInvalid');
      }),
    ]),
  );
}
