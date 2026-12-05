import type { NamedOption } from '@/features/masters/masterApi';
import { textOf } from '@/features/operations/contract';

export const toOptions = (rows: NamedOption[] | undefined) => (rows ?? []).map((item) => ({ id: String(item.id), label: item.label }));

/** A saved place is sent by id (the server copies its name); otherwise the typed name is sent. */
export function placeFields(idKey: string, nameKey: string, id: string, name: string): Record<string, string> {
  if (id) return { [idKey]: id };
  return name.trim() ? { [nameKey]: name.trim() } : {};
}

/** Only what differs from the saved record, so an edit never rewrites fields the user left alone. */
export function changedFields(next: Record<string, string | boolean>, saved: Record<string, unknown>): Record<string, string | boolean> {
  return Object.fromEntries(Object.entries(next).filter(([key, value]) => String(value) !== textOf(saved, key)));
}
