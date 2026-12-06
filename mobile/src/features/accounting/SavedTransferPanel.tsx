import { useState } from 'react';
import { View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppText } from '@/components/AppText';
import { ConfirmationDialog } from '@/components/ConfirmationDialog';
import { showSuccess } from '@/components/Toast';
import type { useMutationGuard } from '@/session/useMutationGuard';
import { formatInr } from '@/utils/money';
import {
  checkSavedTransfer,
  discardSavedTransfer,
  FLOWS,
  type PendingKind,
  removeUnreadableTransfer,
  resendSavedTransfer,
} from './pendingTransfer';
import type { SavedTransferView } from './useSavedTransfer';
import { space } from '@/theme/tokens';

type Dialog = 'send' | 'discard' | 'remove';

/** Shown in place of the transfer form until the saved transfer is resolved. */
export function SavedTransferPanel({
  kind = 'transfer',
  subjectName,
  saved,
  guard,
  accountName,
  refusedOffline,
  onRetry,
  onInfo,
  onSent,
  onResolved,
}: {
  kind?: PendingKind;
  /** The party, pump or wallet of a receipt, payment or recharge. */
  subjectName?: (id: number) => string;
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

  const text = FLOWS[kind].text;
  if (saved.state === 'none') return null;
  if (saved.state === 'loading') return <AppText muted>{t('common.loading')}</AppText>;
  if (saved.state === 'unavailable') {
    return (
      <View style={{ gap: space.md }}>
        <AppText>{t(`${text}StorageUnavailable`)}</AppText>
        <AppButton label={t('common.retry')} onPress={onRetry} />
      </View>
    );
  }
  if (saved.state === 'unreadable') {
    return (
      <View style={{ gap: space.md }}>
        <AppText>{t(`${text}Unreadable`)}</AppText>
        <AppButton label={t('accounts.transferRemoveRecord')} variant="secondary" disabled={guard.submitting} onPress={() => setDialog('remove')} />
        <ConfirmationDialog
          visible={dialog === 'remove'}
          title={t('accounts.transferRemoveRecord')}
          body={t(`${text}RemoveConfirm`)}
          onCancel={() => setDialog(undefined)}
          onConfirm={() => {
            setDialog(undefined);
            void guard.submit(() => removeUnreadableTransfer(kind), onResolved);
          }}
        />
      </View>
    );
  }

  const { record } = saved;
  const { body } = record;
  const summary = [
    formatInr(body.amount),
    ...(kind === 'transfer'
      ? [
        `${t('accounts.transferFrom')}: ${accountName(body.from_payment_account_id!)}`,
        `${t('accounts.transferTo')}: ${accountName(body.to_payment_account_id!)}`,
      ]
      : [subjectName?.((kind === 'receipt' ? body.party_id : kind === 'payment' ? body.fuel_pump_id : body.fastag_account_id)!) ?? '', accountName(body.payment_account_id!)]),
    `${t('ops.entryDate')}: ${body[FLOWS[kind].date as 'transfer_date']}`,
  ].filter(Boolean).join('\n');

  const resolved = (result: 'posted' | 'cancelled') => {
    onInfo(t(result === 'posted' ? `${text}Posted` : `${text}Cancelled`));
    onResolved();
  };

  return (
    <View style={{ gap: space.md }}>
      <AppCard style={{ gap: space.sm }}>
        <AppText variant="title">{t(`${text}PendingTitle`)}</AppText>
        <AppText muted>{t(`${text}PendingIntro`)}</AppText>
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
          if (result === 'not_found') onInfo(t(`${text}NotFound`));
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
        body={`${t(`${text}SendAgainConfirm`)}\n\n${summary}`}
        onCancel={() => setDialog(undefined)}
        onConfirm={() => {
          setDialog(undefined);
          void guard.submit(() => resendSavedTransfer(record), (result) => {
            if (result === 'posted') { showSuccess(t('common.saved')); onSent(); }
            else resolved(result);
          });
        }}
      />
      <ConfirmationDialog
        visible={dialog === 'discard'}
        title={t('accounts.transferDiscard')}
        body={`${t(`${text}DiscardConfirm`)}\n\n${summary}`}
        onCancel={() => setDialog(undefined)}
        onConfirm={() => {
          setDialog(undefined);
          void guard.submit(() => discardSavedTransfer(record), resolved);
        }}
      />
    </View>
  );
}
