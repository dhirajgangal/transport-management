import { useSessionStore } from '@/stores/sessionStore';

// One shared empty list. A new `[]` on each read makes the store subscription render forever.
const NONE: string[] = [];

/** The permissions of the active company, or none while there is no active company. */
export function usePermissions(): string[] {
  return useSessionStore((state) => state.active?.permissions ?? NONE);
}
