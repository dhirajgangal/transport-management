export type KeyValueStore = {
  get(key: string): Promise<string | null>;
  set(key: string, value: string): Promise<void>;
  remove(key: string): Promise<void>;
};

export const TOKEN_KEY = 'tp.bearer';
export const DEVICE_KEY = 'tp.device';
export const LOCALE_KEY = 'tp.locale';
export const THEME_KEY = 'tp.theme';
/** Set once the first-run introduction has been read or skipped. */
export const INTRO_KEY = 'tp.intro';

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
