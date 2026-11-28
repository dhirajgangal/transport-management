import { useState, useSyncExternalStore } from 'react';

import { createOperationRequest } from '@/api/operationRequest';
import { currentIdentity, subscribeIdentity } from './identityBoundary';

export function useOperationRequest() {
  const identity = useSyncExternalStore(subscribeIdentity, currentIdentity, currentIdentity);
  const newEntry = () => ({ identity, submit: createOperationRequest(identity) });
  const [entry, setEntry] = useState(newEntry);
  if (entry.identity !== identity) setEntry(newEntry());
  return [entry.submit, () => setEntry(newEntry())] as const;
}
