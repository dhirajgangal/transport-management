import { getDocumentAsync } from 'expo-document-picker';

import { api } from '@/api/runtime';
import { newIdempotencyKey } from '@/features/operations/contract';

export const fastagReconciliationScope = 'fastag-reconciliation';
export const compensationAccrualScope = 'compensation-accrual';
export const statementImportScope = 'fastag-statement-import';

export async function suggestFastagLink(stagedId: string) {
  const response = await api.request<{ reconciliation?: { id?: number } }>({
    method: 'POST',
    path: `/accounting/fastag/reconciliation/suggest-individual/${stagedId}`,
  });
  return response.data.reconciliation?.id;
}

export async function approveFastagLink(linkId: string) {
  await api.request({
    method: 'POST',
    path: `/accounting/fastag/reconciliation/${linkId}/approve`,
    idempotencyKey: newIdempotencyKey(),
    body: { create_journal: false },
  });
}

export async function accrueCompensation(entryId: string) {
  await api.request({ method: 'POST', path: `/accounting/driver-compensation-entries/${entryId}/accrue` });
}

export async function importFastagStatement(assertCurrent: () => void) {
  assertCurrent();
  const result = await getDocumentAsync({
    copyToCacheDirectory: true,
    multiple: false,
    type: ['text/csv', 'text/comma-separated-values', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-excel'],
  });
  assertCurrent();
  const asset = result.assets?.[0];
  if (result.canceled || !asset) return false;

  const form = new FormData();
  form.append('file', { uri: asset.uri, name: asset.name, type: asset.mimeType ?? 'text/csv' } as unknown as Blob);
  await api.request({ method: 'POST', path: '/accounting/fastag/statement-imports', formData: form });
  return true;
}
