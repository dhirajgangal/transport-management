import * as Crypto from 'expo-crypto';
import * as SQLite from 'expo-sqlite';

import { migrate, type SqlExecutor } from '@/database/migrate';
import { secureStore } from '@/security/secureStore';
import { cipherVersionFromPragma, encryptionVerified } from '@/sync/encryption';

const DATABASE = 'transportpro-secure.db';
const KEY_NAME = 'tp.dbkey';

let database: SQLite.SQLiteDatabase | null = null;
let opening: Promise<SQLite.SQLiteDatabase | null> | null = null;

/** True only when the open database is SQLCipher and its key was accepted. */
export function databaseEncryptionVerified(): boolean {
  return database !== null;
}

function adapt(db: SQLite.SQLiteDatabase): SqlExecutor {
  return {
    exec(sql) {
      return db.execAsync(sql);
    },
    async run(sql, params = []) {
      await db.runAsync(sql, params);
    },
    all<T>(sql: string, params: Parameters<SqlExecutor['run']>[1] = []) {
      return db.getAllAsync<T>(sql, params);
    },
  };
}

async function databaseKey(): Promise<string> {
  const stored = await secureStore.get(KEY_NAME);
  if (stored && /^[0-9a-f]{64}$/.test(stored)) return stored;
  const bytes = await Crypto.getRandomBytesAsync(32);
  const key = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
  await secureStore.set(KEY_NAME, key);
  return key;
}

async function open(): Promise<SQLite.SQLiteDatabase | null> {
  const db = await SQLite.openDatabaseAsync(DATABASE);
  try {
    // A build without SQLCipher ignores PRAGMA key silently, so check before writing anything.
    const version = cipherVersionFromPragma(await db.getAllAsync<Record<string, unknown>>('PRAGMA cipher_version'));
    if (!encryptionVerified(version)) {
      await db.closeAsync();
      return null;
    }
    await db.execAsync(`PRAGMA key = "x'${await databaseKey()}'"`);
    await db.getAllAsync('SELECT count(*) FROM sqlite_master');
    await migrate(adapt(db), new Date().toISOString());
    return db;
  } catch (error) {
    // A file that cannot be read with this key is left in place. Nothing is stored in plain text.
    await db.closeAsync().catch(() => undefined);
    throw error;
  }
}

/** Opens the encrypted database once. Resolves to null when this build cannot encrypt. */
export function openAppDatabase(): Promise<SQLite.SQLiteDatabase | null> {
  opening ??= open()
    .then((db) => {
      database = db;
      return db;
    })
    .catch(() => {
      opening = null;
      return null;
    });
  return opening;
}

export async function closeAppDatabase(): Promise<void> {
  const db = database;
  database = null;
  opening = null;
  await db?.closeAsync();
}

export function appDatabaseExecutor(): SqlExecutor | null {
  return database ? adapt(database) : null;
}
