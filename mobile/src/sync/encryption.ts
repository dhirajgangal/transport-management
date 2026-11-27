/** SQLCipher is present only when PRAGMA cipher_version returns a version string. Expo Go does not. */
export function encryptionVerified(cipherVersion: unknown): boolean {
  return typeof cipherVersion === 'string' && cipherVersion.trim() !== '';
}

export type PersistDecision = 'allowed' | 'encryption_unavailable';

export function persistDecision(encrypted: boolean): PersistDecision {
  return encrypted ? 'allowed' : 'encryption_unavailable';
}

export function cipherVersionFromPragma(rows: readonly Record<string, unknown>[]): string | null {
  const first = rows[0];
  if (!first) return null;
  const value = Object.values(first)[0];
  return typeof value === 'string' && value.trim() !== '' ? value : null;
}
