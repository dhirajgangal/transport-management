import type { TFunction } from 'i18next';

import { resources } from '@/i18n/resources';

const SYSTEM = resources.en.category as Record<string, string>;
const CODE_BY_ENGLISH = new Map(Object.entries(SYSTEM).map(([code, name]) => [name, code]));
// The server's seeded name differs from the shorter English wording used on screen for these.
CODE_BY_ENGLISH.set('Driver Home-to-Truck Travel Fare', 'ticket_fare');
CODE_BY_ENGLISH.set('Other trip expenses', 'other_trip');
CODE_BY_ENGLISH.set('Other vehicle expenses', 'other_vehicle');

/**
 * A system expense category in the app's language, found by its code or its seeded English name.
 * A name the company typed or renamed is shown exactly as typed.
 */
export function categoryName(t: TFunction, name: string, code?: string): string {
  const known = CODE_BY_ENGLISH.get(name) ?? (name === '' && code && code in SYSTEM ? code : undefined);
  return known ? t(`category.${known}`) : name;
}
