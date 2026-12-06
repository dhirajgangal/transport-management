import { useState } from 'react';

import type { ClassifiedError } from '@/api/errors';

/**
 * The server's message for one field, shown under it until that field is changed. `values` is keyed
 * by the server's field names.
 */
export function useServerErrors(failure: unknown, values: Record<string, string>): (name: string) => string | undefined {
  const [sent, setSent] = useState<{ failure: unknown; values: Record<string, string> }>({ failure: null, values: {} });
  if (sent.failure !== failure) {
    setSent({ failure, values });
  }
  const errors = (failure as Partial<ClassifiedError> | null)?.fieldErrors;
  return (name) => (sent.failure === failure && sent.values[name] !== values[name] ? undefined : errors?.[name]?.[0]);
}
