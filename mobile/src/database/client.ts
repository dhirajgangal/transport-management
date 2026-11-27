import * as SQLite from 'expo-sqlite';

import { migrate, type SqlExecutor } from '@/database/migrate';
import { cipherVersionFromPragma, encryptionVerified } from '@/sync/encryption';

let database: SQLite.SQLiteDatabase | null = null;
let encrypted = false;

export function databaseEncryptionVerified(): boolean {
  return encrypted;
}

function adapt(db: SQLite.SQLiteDatabase): SqlExecutor {
  return {
    exec(sql) {
      return db.execAsync(sql);
    },
    async run(sql, params = []) {
      await db.runAsync(sql, ...params);
    },
    all<T>(sql: string, params: (string | number | null)[] = []) {
      return db.getAllAsync<T>(sql, ...params);
    },
  };
}

export async function openAppDatabase(): Promise<SQLite.SQLiteDatabase> {
  if (database) {
    return database;
  }
  database = await SQLite.openDatabaseAsync('transportpro.db');
  encrypted = await probeEncryption(database);
  await migrate(adapt(database), new Date().toISOString());
  return database;
}

async function probeEncryption(db: SQLite.SQLiteDatabase): Promise<boolean> {
  try {
    const rows = await db.getAllAsync<Record<string, unknown>>('PRAGMA cipher_version');
    return encryptionVerified(cipherVersionFromPragma(rows));
  } catch {
    return false;
  }
}

export async function closeAppDatabase(): Promise<void> {
  if (!database) {
    return;
  }
  await database.closeAsync();
  database = null;
  encrypted = false;
}

export function appDatabaseExecutor(): SqlExecutor | null {
  return database ? adapt(database) : null;
}
