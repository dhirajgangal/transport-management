import * as SecureStore from 'expo-secure-store';

import type { KeyValueStore } from '@/security/memoryStore';

export const secureStore: KeyValueStore = {
  get(key) {
    return SecureStore.getItemAsync(key);
  },
  async set(key, value) {
    await SecureStore.setItemAsync(key, value);
  },
  async remove(key) {
    await SecureStore.deleteItemAsync(key);
  },
};
