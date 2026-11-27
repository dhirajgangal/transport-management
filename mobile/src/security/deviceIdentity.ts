import { DEVICE_KEY, type KeyValueStore } from '@/security/memoryStore';

export async function getOrCreateDeviceUuid(store: KeyValueStore): Promise<string> {
  const existing = await store.get(DEVICE_KEY);
  if (existing) {
    return existing;
  }
  const created = globalThis.crypto?.randomUUID?.() ?? `device-${Date.now()}`;
  await store.set(DEVICE_KEY, created);
  return created;
}
