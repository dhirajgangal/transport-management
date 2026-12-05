import { MIGRATION_V1, MIGRATION_V2, MIGRATION_V3 } from '@/database/schema';

export type SqlValue = string | number | null | Uint8Array;

export type SqlExecutor = {
  exec(sql: string): Promise<void>;
  run(sql: string, params?: SqlValue[]): Promise<void>;
  all<T>(sql: string, params?: SqlValue[]): Promise<T[]>;
};

const MIGRATIONS = [MIGRATION_V1, MIGRATION_V2, MIGRATION_V3];

export async function migrate(db: SqlExecutor, nowIso: string): Promise<number> {
  await db.exec(`CREATE TABLE IF NOT EXISTS schema_migrations (
    version INTEGER PRIMARY KEY NOT NULL,
    applied_at TEXT NOT NULL
  )`);
  for (const [index, statements] of MIGRATIONS.entries()) {
    const version = index + 1;
    const done = await db.all<{ version: number }>('SELECT version FROM schema_migrations WHERE version = ?', [version]);
    if (done.length > 0) continue;
    await withTransaction(db, async () => {
      await db.exec(statements);
      await db.run('INSERT INTO schema_migrations (version, applied_at) VALUES (?, ?)', [version, nowIso]);
    });
  }
  return MIGRATIONS.length;
}

export async function withTransaction<T>(db: SqlExecutor, work: () => Promise<T>): Promise<T> {
  await db.exec('BEGIN');
  try {
    const result = await work();
    await db.exec('COMMIT');
    return result;
  } catch (error) {
    await db.exec('ROLLBACK');
    throw error;
  }
}
