import type { Spot } from '@/components/art/spots';
import type { QuickAction } from '@/navigation/shell';

/** Drawings and wording for the entry shortcuts, shared by every home and the driver's trip. */
export const entryActionArtwork: Record<QuickAction['id'], Spot> = {
  trip: 'trip',
  diesel: 'diesel',
  expense: 'expense',
  receipt: 'receipt',
};

export const entryActionLabelKey = {
  trip: 'dashboard.actionTrip',
  diesel: 'dashboard.actionDiesel',
  expense: 'dashboard.actionExpense',
  receipt: 'dashboard.actionReceipt',
} as const;
