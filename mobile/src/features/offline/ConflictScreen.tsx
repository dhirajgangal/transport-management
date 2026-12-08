import { useState } from 'react';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import * as Crypto from 'expo-crypto';

import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppScreen } from '@/components/AppScreen';
import { ConfirmationDialog } from '@/components/ConfirmationDialog';
import { FactRows } from '@/components/FactRows';
import { StateCard } from '@/components/StateCard';
import { appDatabaseExecutor } from '@/database/client';
import { correctableAction, entrySummary, entryTitle, featureHeld, refusalKey, stateKey } from '@/features/offline/entryPresentation';
import { useSendOnce } from '@/features/shared/useSendOnce';
import { discardEntry, retryEntry } from '@/sync/outbox';
import { currentScope, useSyncStore } from '@/sync/syncStore';

/** Closes the server's open conflict for an entry the user has dropped. Best effort: it is only a note. */
async function closeServerConflict(operationUuid: string): Promise<void> {
  const response = await api.request<{ conflicts: { id: number; operation_uuid: string }[] }>({ method: 'GET', path: '/sync/conflicts' });
  for (const conflict of response.data.conflicts.filter((row) => row.operation_uuid === operationUuid)) {
    await api.request({ method: 'POST', path: `/sync/conflicts/${conflict.id}/resolve`, body: { resolution_action: 'review' } });
  }
}

export function ConflictScreen({ operationUuid }: { operationUuid: string }) {
  const { t } = useTranslation();
  const router = useRouter();
  const sendOnce = useSendOnce();
  const [confirming, setConfirming] = useState(false);
  const { queue, load, sync, bootstrap } = useSyncStore();
  const row = queue.find((item) => item.operation_uuid === operationUuid);
  const header = { title: t('sync.reviewTitle'), subtitle: t('sync.reviewSubtitle'), icon: 'sync' as const, fallback: '/(app)/sync' as const };
  const back = () => router.replace('/(app)/sync');

  if (!row) {
    return (
      <AppScreen scroll header={header} footer={<AppButton label={t('common.back')} onPress={back} />}>
        <StateCard icon="offline" title={t('sync.gone')} body={t('sync.safety')} />
      </AppScreen>
    );
  }

  const refused = row.state === 'rejected' || row.state === 'conflict';
  // The same id with different contents may already be saved on the server, so it is never resent.
  const retryable = refused && row.last_error_code !== 'sync_idempotency_payload_conflict';
  // A definite refusal of something the person typed is fixed in the form, not sent again unchanged.
  const correctable = correctableAction(row) !== null;
  const act = (work: () => Promise<void>) => sendOnce((done) => {
    void work().finally(done);
  });
  const retry = () => act(async () => {
    const db = appDatabaseExecutor();
    const scope = currentScope();
    if (!db || !scope) return;
    await retryEntry(db, scope, row.operation_uuid, Crypto.randomUUID());
    await load();
    void sync();
    back();
  });
  const discard = () => act(async () => {
    const db = appDatabaseExecutor();
    const scope = currentScope();
    setConfirming(false);
    if (!db || !scope) return;
    if (row.state === 'conflict') await closeServerConflict(row.operation_uuid).catch(() => undefined);
    await discardEntry(db, scope, row.operation_uuid);
    await load();
    back();
  });

  return (
    <AppScreen
      scroll
      header={header}
      footer={
        <>
          {correctable ? <AppButton label={t('sync.correct')} trailing="›" onPress={() => router.push(`/(app)/sync/correct?op=${row.operation_uuid}`)} /> : null}
          {retryable ? <AppButton label={t('sync.retry')} variant={correctable ? 'secondary' : undefined} trailing="›" onPress={retry} /> : null}
          <AppButton label={t('sync.discard')} variant="dangerSoft" onPress={() => setConfirming(true)} />
        </>
      }
    >
      <StateCard
        icon="offline"
        title={refused ? t('sync.check') : t(stateKey(row))}
        body={row.state === 'pending' && !featureHeld(row) ? t('sync.pendingBody') : t(refusalKey(row))}
      />
      <AppCard>
        <FactRows
          facts={[
            { label: t('sync.entry'), value: entryTitle(t, row) },
            { label: t('sync.details'), value: entrySummary(t, row, bootstrap?.trips) },
            { label: t('sync.serverAnswer'), value: row.error_message ?? '' },
            { label: t('sync.attempts'), value: String(row.attempts) },
          ]}
        />
      </AppCard>
      <ConfirmationDialog
        visible={confirming}
        title={t('sync.discard')}
        body={t('sync.discardBody')}
        confirmLabel={t('sync.discard')}
        tone="danger"
        onConfirm={discard}
        onCancel={() => setConfirming(false)}
      />
    </AppScreen>
  );
}
