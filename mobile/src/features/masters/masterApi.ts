import { api } from '@/api/runtime';
import { asRecord, collectionOf, masterListPath, readPageMeta, stripDriverRestricted } from '@/features/masters/contract';
import type { MasterDefinition } from '@/features/masters/catalog';

export async function loadMasterPage(
  definition: MasterDefinition,
  input: { page: number; search: string; filter: string; role: string },
  signal?: AbortSignal,
): Promise<{ items: Record<string, unknown>[]; page: number; lastPage: number; total: number | null }> {
  const filters = definition.filterParam && input.filter ? { [definition.filterParam]: input.filter } : {};
  const response = await api.request<Record<string, unknown>>({
    method: 'GET',
    path: masterListPath(definition.listPath, { page: input.page, search: input.search, filters }),
    signal,
  });
  const meta = readPageMeta(response.meta);
  return {
    items: collectionOf(response.data, definition.collection).map((row) => stripDriverRestricted(row, input.role)),
    page: meta.page,
    lastPage: meta.lastPage,
    total: meta.total,
  };
}

export async function loadMasterRecord(
  definition: MasterDefinition,
  id: number,
  role: string,
  signal?: AbortSignal,
): Promise<Record<string, unknown>> {
  if (definition.hasShow) {
    const response = await api.request<Record<string, unknown>>({
      method: 'GET',
      path: `${definition.resourcePath}/${id}`,
      signal,
    });
    const record = asRecord(response.data[definition.itemKey]);
    if (!record) {
      throw new Error('missing record');
    }
    return stripDriverRestricted(record, role);
  }

  // These have no show route: look in the live list, then among the archived ones.
  for (const filter of ['', 'archived']) {
    let page = 1;
    let lastPage = 1;
    while (page <= lastPage && page <= 10) {
      const batch = await loadMasterPage(definition, { page, search: '', filter, role }, signal);
      const found = batch.items.find((row) => row.id === id);
      if (found) {
        return found;
      }
      lastPage = batch.lastPage;
      page += 1;
    }
  }
  throw new Error('missing record');
}

export function submitMaster(
  definition: MasterDefinition,
  mode: 'create' | 'edit',
  id: number | null,
  body: Record<string, string | null>,
): Promise<unknown> {
  if (mode === 'create') {
    return api.request({ method: 'POST', path: definition.resourcePath, body });
  }
  return api.request({ method: 'PATCH', path: `${definition.resourcePath}/${id}`, body });
}

export function archiveMaster(definition: MasterDefinition, id: number): Promise<unknown> {
  return api.request({ method: 'DELETE', path: `${definition.resourcePath}/${id}` });
}

export function restoreMaster(definition: MasterDefinition, id: number): Promise<unknown> {
  return api.request({ method: 'POST', path: `${definition.resourcePath}/${id}/restore` });
}

export type NamedOption = { id: number; label: string; code?: string };

export async function loadDropdowns(signal?: AbortSignal): Promise<Record<string, NamedOption[]>> {
  const response = await api.request<Record<string, unknown>>({ method: 'GET', path: '/masters/dropdowns', signal });
  const options = asRecord(response.data.options) ?? {};
  const result: Record<string, NamedOption[]> = {};
  for (const [key, value] of Object.entries(options)) {
    if (!Array.isArray(value)) {
      continue;
    }
    result[key] = value.flatMap((item) => {
      const record = asRecord(item);
      if (!record || typeof record.id !== 'number') {
        return [];
      }
      const name = record.name;
      const registration = record.registration_number;
      const label = typeof name === 'string' && name !== ''
        ? name
        : typeof registration === 'string'
          ? registration
          : String(record.id);
      return [{ id: record.id, label, ...(typeof record.code === 'string' ? { code: record.code } : {}) }];
    });
  }
  return result;
}
