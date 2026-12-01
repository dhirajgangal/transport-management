import type { TFunction } from 'i18next';

import type { Tone } from '@/components/StatusBadge';
import { resources } from '@/i18n/resources';

/**
 * The words the API sends for types and states, in the reader's language. A word this version does
 * not know is shown as the server wrote it, with underscores opened out.
 */
export function valueLabel(t: TFunction, value: string): string {
  if (value === '') {
    return '';
  }
  return Object.prototype.hasOwnProperty.call(resources.en.values, value)
    ? t(`values.${value as keyof typeof resources.en.values}`)
    : value.replace(/_/g, ' ');
}

export function statusTone(status: string): Tone {
  if (['active', 'posted', 'open', 'settled', 'matched', 'approved', 'trial_active'].includes(status)) {
    return 'success';
  }
  if (['inactive', 'draft', 'on_leave', 'partial', 'soft_closed', 'pending_payment', 'past_due', 'match_suggested', 'partially_matched', 'review_required', 'pending_review', 'unmatched'].includes(status)) {
    return 'warning';
  }
  return ['reversed', 'cancelled', 'failed', 'terminated', 'expired', 'trial_expired', 'suspended', 'conflict', 'duplicate'].includes(status)
    ? 'error'
    : 'neutral';
}
