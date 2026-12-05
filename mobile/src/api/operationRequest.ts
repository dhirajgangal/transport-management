import { currentIdentity } from '@/session/identityBoundary';
import { api } from './runtime';
import type { RequestOptions } from './client';
import { createOperationIntent } from '@/session/operationIntent';

// These mobile creates call Laravel's IdempotencyService, including the driver aliases.
const replayable = /^\/(?:fuel-tank-movements|trips\/\d+\/stops\/\d+\/progress|trips\/\d+\/fuel-readings|support\/tickets|support\/tickets\/\d+\/replies|trips|(?:driver\/)?(?:diesel-entries|trip-expenses)|trips\/\d+\/(?:advances|loads|stops|advance-returns|compensation-entries)|accounting\/(?:vehicle-loans|capital-transactions|partner-current-transactions|vehicle-acquisitions|distribution-runs\/calculate|cash-credit-facilities|fastag-accounts|driver-salary-records|drivers\/\d+\/salary-advances|driver-salary-advances\/\d+\/allocate|driver-salary-records\/\d+\/payments|driver-compensation-entries\/\d+\/payments|driver-advance-settlements\/\d+\/reimbursement-payments|fastag-accounts\/\d+\/balance-checks|trips\/\d+\/advance-settlements\/post))$/;

export function createOperationRequest(identity = currentIdentity()) {
  const submit = createOperationIntent(identity);
  return (options: Pick<RequestOptions, 'path'> & { method: 'POST' | 'PATCH' | 'PUT'; body: Record<string, unknown> }) => {
    // ADR-021 hashes raw JSON. Keep field order stable, including nested allocations.
    const payload = JSON.stringify(options.body, (_name, value: unknown) => {
      if (value === null || typeof value !== 'object' || Array.isArray(value)) return value;
      const record = value as Record<string, unknown>;
      return Object.fromEntries(Object.keys(record).sort().map((key) => [key, record[key]]));
    });
    return submit(options.path, payload, replayable.test(options.path), (key) =>
      api.request({ ...options, body: { ...JSON.parse(payload), client_uuid: key }, idempotencyKey: key }));
  };
}
