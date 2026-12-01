import { getDocumentAsync } from 'expo-document-picker';

import { api } from '@/api/runtime';
import { File } from 'expo-file-system';
import { createOperationIntent } from '@/session/operationIntent';
import { subscribeIdentity } from '@/session/identityBoundary';
import { copyPickedFile } from '@/features/documents/pickerOptions';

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
    body: { create_journal: false },
  });
}

export async function accrueCompensation(entryId: string) {
  await api.request({ method: 'POST', path: `/accounting/driver-compensation-entries/${entryId}/accrue` });
}

let statementIntent: ReturnType<typeof createOperationIntent> | undefined;
subscribeIdentity(() => { statementIntent = undefined; });

export async function importFastagStatement(assertCurrent: () => void) {
  assertCurrent();
  const result = await getDocumentAsync({
    copyToCacheDirectory: copyPickedFile,
    multiple: false,
    type: ['text/csv', 'text/comma-separated-values', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-excel'],
  });
  assertCurrent();
  const asset = result.assets?.[0];
  if (result.canceled || !asset) return false;

  // Laravel rejects statements larger than 8 MB. Avoid buffering those in JS.
  const nativeFile = asset.file ? undefined : new File(asset.uri);
  if ((asset.file?.size ?? nativeFile?.size ?? asset.size ?? 0) > 8_000_000) {
    throw new Error('Statement exceeds the upload size limit.');
  }
  const bytes = asset.file ? new Uint8Array(await asset.file.arrayBuffer()) : await nativeFile!.bytes();
  assertCurrent();
  const intent = statementIntent ??= createOperationIntent();
  const path = '/accounting/fastag/statement-imports';
  await intent(path, { name: asset.name, bytes }, true, async (key) => {
    const form = new FormData();
    form.append('file', asset.file ?? { name: asset.name, type: asset.mimeType || 'text/csv', bytes: async () => bytes } as unknown as Blob);
    form.append('idempotency_key', key);
    await api.request({ method: 'POST', path, formData: form });
  });
  if (statementIntent === intent) statementIntent = undefined;
  return true;
}
