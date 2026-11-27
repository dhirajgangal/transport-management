import { api } from '@/api/runtime';
import { asRecord, collectionOf } from '@/features/masters/contract';

export async function loadObject(path: string, signal?: AbortSignal): Promise<Record<string, unknown>> {
  const response = await api.request<Record<string, unknown>>({ method: 'GET', path, signal });
  return response.data;
}

export async function loadRows(path: string, key: string, signal?: AbortSignal): Promise<Record<string, unknown>[]> {
  const data = await loadObject(path, signal);
  return collectionOf(data, key);
}

export function recordOf(value: unknown): Record<string, unknown> | null {
  return asRecord(value);
}
