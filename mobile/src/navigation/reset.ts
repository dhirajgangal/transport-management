import type { useRouter } from 'expo-router';

/**
 * Opens Home with nothing underneath. Used after a company switch so that no screen belonging to the
 * previous company, including a half-typed form, stays in the history.
 */
export function openFreshHome(router: Pick<ReturnType<typeof useRouter>, 'dismissTo'>): void {
  router.dismissTo('/(app)/home');
}
