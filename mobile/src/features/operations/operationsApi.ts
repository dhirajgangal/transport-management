import type { ClassifiedError } from '@/api/errors';
import { api } from '@/api/runtime';
import type { PageMeta } from '@/api/client';
import { asRecord, collectionOf, readPageMeta } from '@/features/masters/contract';
import { stripDriverTree, tripListPath } from '@/features/operations/contract';

export type OperationPage = {
  items: Record<string, unknown>[];
  page: number;
  lastPage: number;
  total: number | null;
};

export async function loadCollection(
  path: string,
  key: string,
  role: string,
  signal?: AbortSignal,
): Promise<OperationPage> {
  const response = await api.request<Record<string, unknown>>({ method: 'GET', path, signal });
  const meta = readPageMeta(response.meta as PageMeta | null);
  return {
    items: collectionOf(response.data, key).map((row) => asRecord(stripDriverTree(row, role)) ?? row),
    page: meta.page,
    lastPage: meta.lastPage,
    total: meta.total,
  };
}

export function loadTrips(
  input: { page: number; status: string; role: string; search?: string; vehicleId?: string },
  signal?: AbortSignal,
): Promise<OperationPage> {
  return loadCollection(tripListPath({ page: input.page, status: input.status, search: input.search, vehicleId: input.vehicleId }), 'trips', input.role, signal);
}

export function loadRecentTrips(role: string, signal?: AbortSignal): Promise<OperationPage> {
  return loadCollection(tripListPath({ page: 1, perPage: 5 }), 'trips', role, signal);
}

export function loadDiesel(role: string, page: number, signal?: AbortSignal): Promise<OperationPage> {
  return loadCollection(`/diesel-entries?page=${page}&per_page=20`, 'diesel_entries', role, signal);
}

export function loadExpenses(role: string, page: number, signal?: AbortSignal, status = ''): Promise<OperationPage> {
  return loadCollection(`/trip-expenses?page=${page}&per_page=20${status ? `&approval_status=${status}` : ''}`, 'trip_expenses', role, signal);
}

export function readClassified(error: unknown): ClassifiedError | null {
  if (typeof error !== 'object' || error === null || !('kind' in error) || !('message' in error)) {
    return null;
  }
  return error as ClassifiedError;
}

export async function loadTrip(id: number, role: string, signal?: AbortSignal): Promise<Record<string, unknown>> {
  const response = await api.request<Record<string, unknown>>({ method: 'GET', path: `/trips/${id}`, signal });
  const trip = asRecord(stripDriverTree(response.data.trip, role));
  if (!trip) {
    throw new Error('missing trip');
  }
  const loads = collectionOf({ loads: response.data.loads }, 'loads').map((row) => asRecord(stripDriverTree(row, role)) ?? row);
  return { ...trip, loads };
}
