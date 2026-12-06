import { createContext } from 'react';

/** `resolved` is true once every field that was reported empty has been filled. */
export const RequiredState = createContext<{ missing: boolean; resolved: boolean; report: (delta: number) => void }>({
  missing: false,
  resolved: false,
  report: () => undefined,
});
