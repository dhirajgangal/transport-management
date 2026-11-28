import { useState } from 'react';
import { View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppText } from '@/components/AppText';
import { ConfirmationDialog } from '@/components/ConfirmationDialog';
import type { useMutationGuard } from '@/session/useMutationGuard';
import { formatInr } from '@/utils/money';
import {
  checkSavedTransfer,
  discardSavedTransfer,
  removeUnreadableTransfer,
  resendSavedTransfer,
} from './pendingTransfer';
import type { SavedTransferView } from './useSavedTransfer';

type Dialog = 'send' | 'discard' | 'remove';

/** Shown in place of the transfer form until the saved transfer is resolved. */
export function SavedTransferPanel({
  saved,
  guard,
  accountName,
  refusedOffline,
  onRetry,
  onInfo,
  onSent,
  onResolved,
}: {
  saved: SavedTransferView;
  guard: ReturnType<typeof useMutationGuard>;
  accountName: (id: number) => string;
  /** True when offline. The caller shows the message. */
  refusedOffline: () => boolean;
  onRetry: () => void;
  onInfo: (message: string) => void;
  /** The server confirmed a resend. */
  onSent: () => void;
  /** The record is gone for another reason; lists may have changed. */
  onResolved: () => void;
}) {
  const { t } = useTranslation();
  const [dialog, setDialog] = useState<Dialog>();

  if (saved.state === 'none') return null;
  if (saved.state === 'loading') return <AppText muted>{t('common.loading')}</AppText>;
  if (saved.state === 'unavailable') {
    return (
      <View style={{ gap: 12 }}>
        <AppText>{t('accounts.transferStorageUnavailable')}</AppText>
        <AppButton label={t('common.retry')} onPress={onRetry} />
      </View>
    );
  }
  if (saved.state === 'unreadable') {
    return (
      <View style={{ gap: 12 }}>
        <AppText>{t('accounts.transferUnreadable')}</AppText>
        <AppButton label={t('accounts.transferRemoveRecord')} variant="secondary" disabled={guard.submitting} onPress={() => setDialog('remove')} />
        <ConfirmationDialog
          visible={dialog === 'remove'}
          title={t('accounts.transferRemoveRecord')}
          body={t('accounts.transferRemoveConfirm')}
          onCancel={() => setDialog(undefined)}
          onConfirm={() => {
            setDialog(undefined);
            void guard.submit(() => removeUnreadableTransfer(), onResolved);
          }}
        />
      </View>
    );
  }

  const { record } = saved;
  const summary = [
    formatInr(record.body.amount),
    `${t('accounts.transferFrom')}: ${accountName(record.body.from_payment_account_id)}`,
    `${t('accounts.transferTo')}: ${accountName(record.body.to_payment_account_id)}`,
    `${t('ops.entryDate')}: ${record.body.transfer_date}`,
  ].join('\n');

  const resolved = (result: 'posted' | 'cancelled') => {
    onInfo(t(result === 'posted' ? 'accounts.transferPosted' : 'accounts.transferCancelled'));
    onResolved();
  };

  return (
    <View style={{ gap: 12 }}>
      <AppCard style={{ gap: 8 }}>
        <AppText weight="bold" style={{ fontSize: 20 }}>{t('accounts.transferPendingTitle')}</AppText>
        <AppText muted>{t('accounts.transferPendingIntro')}</AppText>
        <AppText weight="semibold">{summary}</AppText>
        <AppText muted>{`${t('accounts.transferLastSent')}: ${new Date(record.lastSentAt).toLocaleString()}`}</AppText>
      </AppCard>
      <AppButton label={t(guard.submitting ? 'common.loading' : 'accounts.transferSendAgain')} disabled={guard.submitting} onPress={() => {
        onInfo('');
        if (!refusedOffline()) setDialog('send');
      }} />
      <AppButton label={t('accounts.transferCheck')} variant="secondary" disabled={guard.submitting} onPress={() => {
        onInfo('');
        if (refusedOffline()) return;
        void guard.submit(() => checkSavedTransfer(record), (result) => {
          if (result === 'not_found') onInfo(t('accounts.transferNotFound'));
          else resolved(result);
        });
      }} />
      <AppButton label={t('accounts.transferDiscard')} variant="secondary" disabled={guard.submitting} onPress={() => {
        onInfo('');
        if (!refusedOffline()) setDialog('discard');
      }} />
      <ConfirmationDialog
        visible={dialog === 'send'}
        title={t('accounts.transferSendAgain')}
        body={`${t('accounts.transferSendAgainConfirm')}\n\n${summary}`}
        onCancel={() => setDialog(undefined)}
        onConfirm={() => {
          setDialog(undefined);
          void guard.submit(() => resendSavedTransfer(record), (result) => {
            if (result === 'posted') onSent();
            else resolved(result);
          });
        }}
      />
      <ConfirmationDialog
        visible={dialog === 'discard'}
        title={t('accounts.transferDiscard')}
        body={`${t('accounts.transferDiscardConfirm')}\n\n${summary}`}
        onCancel={() => setDialog(undefined)}
        onConfirm={() => {
          setDialog(undefined);
          void guard.submit(() => discardSavedTransfer(record), resolved);
        }}
      />
    </View>
  );
}
