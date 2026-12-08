import * as Crypto from 'expo-crypto';
import { Platform } from 'react-native';
import { create } from 'zustand';

import type { EntitlementState } from '@/features/subscription/features';
import { api } from '@/api/runtime';
import { appDatabaseExecutor, openAppDatabase } from '@/database/client';
import { DEVICE_KEY } from '@/security/memoryStore';
import { secureStore } from '@/security/secureStore';
import { appQueryClient, currentIdentity, isCurrentGeneration } from '@/session/identityBoundary';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { useSessionStore } from '@/stores/sessionStore';
import { runSync } from '@/sync/engine';
import { listQueue, readMeta, type QueueRow, type Scope } from '@/sync/outbox';

export type Bootstrap = {
  masters: {
    vehicles: { id: number; registration_number: string; current_odometer: string | null }[];
    drivers?: { id: number; name: string }[];
    expense_categories: { id: number; code?: string; name: string; requires_custom_name: boolean; requires_description: boolean }[];
    fuel_pumps: { id: number; name: string; current_diesel_rate?: string | null }[];
  };
  trips: { id: number; trip_number?: string | null; status: string; vehicle_id: number | null; driver_id: number | null }[];
  subscription?: EntitlementState;
};

type SyncStore = {
  /** null until checked; false when this build cannot encrypt, so nothing is stored. */
  available: boolean | null;
  owner: string;
  queue: QueueRow[];
  bootstrap: Bootstrap | null;
  refreshedAt: string | null;
  syncing: boolean;
  error: string;
  load: () => Promise<void>;
  sync: () => Promise<void>;
};

export function currentScope(): Scope | null {
  const { user, active, sessionCoherent } = useSessionStore.getState();
  return user && active && sessionCoherent ? { userId: user.id, companyId: active.company.id } : null;
}

const ownerOf = (scope: Scope | null) => (scope ? `${scope.userId}:${scope.companyId}` : '');

export async function deviceIdentity(): Promise<{ uuid: string; platform: string }> {
  let uuid = await secureStore.get(DEVICE_KEY);
  // The sign-in device id may predate UUIDs; the sync API requires one.
  if (!uuid || !/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(uuid)) {
    const stored = await secureStore.get('tp.syncdevice');
    uuid = stored ?? Crypto.randomUUID();
    if (!stored) await secureStore.set('tp.syncdevice', uuid);
  }
  return { uuid, platform: Platform.OS };
}

let running: Promise<void> | null = null;
let again = false;

export const useSyncStore = create<SyncStore>((set, get) => ({
  available: null,
  owner: '',
  queue: [],
  bootstrap: null,
  refreshedAt: null,
  syncing: false,
  error: '',
  async load() {
    await openAppDatabase();
    const db = appDatabaseExecutor();
    const scope = currentScope();
    const owner = ownerOf(scope);
    if (!db || !scope) {
      set({ available: db !== null, owner, queue: [], bootstrap: null, refreshedAt: null, error: '' });
      return;
    }
    const [queue, meta] = await Promise.all([listQueue(db, scope), readMeta(db, scope)]);
    if (ownerOf(currentScope()) !== owner) return;
    set({
      available: true,
      owner,
      queue,
      bootstrap: meta?.bootstrap_json ? (JSON.parse(meta.bootstrap_json) as Bootstrap) : null,
      refreshedAt: meta?.last_bootstrap_at ?? null,
      error: get().owner === owner ? get().error : '',
    });
  },
  sync() {
    if (running) {
      again = true;
      return running;
    }
    running = (async () => {
      do {
        again = false;
        await get().load();
        const db = appDatabaseExecutor();
        const scope = currentScope();
        if (!db || !scope || !useConnectivityStore.getState().online) return;
        // A session restored without a connection is checked with the server before anything is sent.
        if (useSessionStore.getState().offlineSession && !(await useSessionStore.getState().revalidate())) return;
        const { generation } = currentIdentity();
        set({ syncing: true, error: '' });
        try {
          const outcome = await runSync({ db, api, scope, isCurrent: () => isCurrentGeneration(generation), device: deviceIdentity });
          if (outcome.applied > 0 && isCurrentGeneration(generation)) {
            void appQueryClient.invalidateQueries({ predicate: (query) => query.queryKey[0] === 'tenant' });
          }
        } catch (error) {
          if (isCurrentGeneration(generation)) set({ error: String((error as { message?: unknown } | null)?.message ?? '') });
        } finally {
          set({ syncing: false });
          await get().load();
        }
      } while (again);
    })().finally(() => {
      running = null;
    });
    return running;
  },
}));
