import type { QuickAction } from '@/navigation/shell';

/** Kit artwork and wording for the entry shortcuts, shared by every home and the driver's trip. */
export const entryActionArtwork: Record<QuickAction['id'], number> = {
  trip: require('../../../assets/kit/trip.webp') as number,
  diesel: require('../../../assets/kit/diesel.webp') as number,
  expense: require('../../../assets/kit/expense.webp') as number,
  receipt: require('../../../assets/kit/collection.webp') as number,
};

export const entryActionLabelKey = {
  trip: 'dashboard.actionTrip',
  diesel: 'dashboard.actionDiesel',
  expense: 'dashboard.actionExpense',
  receipt: 'dashboard.actionReceipt',
} as const;
