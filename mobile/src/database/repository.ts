import { activateCompanyNamespaceSql } from '@/database/schema';
import type { SqlExecutor } from '@/database/migrate';
import { persistDecision } from '@/sync/encryption';
import { isAllowlisted, type LocalOperation } from '@/sync/protocol';

export type PendingOperationRow = {
  operation_uuid: string;
  operation_type: string;
  state: string;
  payload_json: string;
};

export type OfflineRepository = {
  listActivePending(userId: number, companyId: number): Promise<PendingOperationRow[]>;
  activateCompany(userId: number, companyId: number): Promise<void>;
};

export async function enqueuePending(
  db: SqlExecutor,
  encrypted: boolean,
  row: LocalOperation & { user_id: number; company_id: number; created_at: string },
): Promise<'stored' | 'refused'> {
  if (persistDecision(encrypted) !== 'allowed' || !isAllowlisted(row.operation_type)) {
    return 'refused';
  }
  await db.run(
    `INSERT INTO pending_operations (
      operation_uuid, user_id, company_id, operation_type, client_entity_uuid, payload_json,
      depends_on_operation_uuid, attempts, state, quarantined, created_at
    ) VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, 0, ?)`,
    [row.operation_uuid, row.user_id, row.company_id, row.operation_type, row.client_entity_uuid, row.payload_json, row.depends_on_operation_uuid, row.state, row.created_at],
  );
  return 'stored';
}

export function createOfflineRepository(db: SqlExecutor): OfflineRepository {
  return {
    async listActivePending(userId, companyId) {
      return db.all<PendingOperationRow>(
        `SELECT operation_uuid, operation_type, state, payload_json
         FROM pending_operations
         WHERE user_id = ? AND company_id = ? AND quarantined = 0`,
        [userId, companyId],
      );
    },
    async activateCompany(userId, companyId) {
      for (const statement of activateCompanyNamespaceSql(userId, companyId)) {
        await db.run(statement.sql, statement.params);
      }
    },
  };
}
