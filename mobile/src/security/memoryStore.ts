export type KeyValueStore = {
  get(key: string): Promise<string | null>;
  set(key: string, value: string): Promise<void>;
  remove(key: string): Promise<void>;
};

export const TOKEN_KEY = 'tp.bearer';
export const DEVICE_KEY = 'tp.device';
export const LOCALE_KEY = 'tp.locale';
export const THEME_KEY = 'tp.theme';
/** The role picked before sign-in. It only shapes the signed-out screens and is never sent as authority. */
export const ROLE_KEY = 'tp.role';
/** The language picked on this phone, kept across accounts. */
export const DEVICE_LOCALE_KEY = 'tp.locale.device';

export function createMemoryStore(): KeyValueStore {
  const values = new Map<string, string>();
  return {
    async get(key) {
      return values.get(key) ?? null;
    },
    async set(key, value) {
      values.set(key, value);
    },
    async remove(key) {
      values.delete(key);
    },
  };
}

export async function readToken(store: KeyValueStore): Promise<string | null> {
  const token = await store.get(TOKEN_KEY);
  return token && token.length > 0 ? token : null;
}

export async function writeToken(store: KeyValueStore, token: string): Promise<void> {
  await store.set(TOKEN_KEY, token);
}

export async function clearToken(store: KeyValueStore): Promise<void> {
  await store.remove(TOKEN_KEY);
}
