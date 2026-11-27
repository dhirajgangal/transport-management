import { MIGRATION_V1, SCHEMA_VERSION } from '@/database/schema';

export type SqlExecutor = {
  exec(sql: string): Promise<void>;
  run(sql: string, params?: (string | number | null)[]): Promise<void>;
  all<T>(sql: string, params?: (string | number | null)[]): Promise<T[]>;
};

export async function migrate(db: SqlExecutor, nowIso: string): Promise<number> {
  await db.exec(`CREATE TABLE IF NOT EXISTS schema_migrations (
    version INTEGER PRIMARY KEY NOT NULL,
    applied_at TEXT NOT NULL
  )`);
  const existing = await db.all<{ version: number }>(
    'SELECT version FROM schema_migrations WHERE version = ?',
    [SCHEMA_VERSION],
  );
  if (existing.length === 0) {
    await db.exec(MIGRATION_V1);
    await db.run('INSERT INTO schema_migrations (version, applied_at) VALUES (?, ?)', [
      SCHEMA_VERSION,
      nowIso,
    ]);
  }
  return SCHEMA_VERSION;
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
