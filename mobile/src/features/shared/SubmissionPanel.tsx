import { useState } from 'react';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppText } from '@/components/AppText';
import { ConfirmationDialog } from '@/components/ConfirmationDialog';
import { showSuccess } from '@/components/Toast';
import { mutationRefusedOffline } from '@/features/operations/contract';
import { readClassified } from '@/features/operations/operationsApi';
import { discardSubmission, resendSubmission, type SavedSubmission } from '@/features/shared/savedSubmission';
import { useSendOnce } from '@/features/shared/useSendOnce';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { useTheme } from '@/theme/ThemeProvider';
import { space } from '@/theme/tokens';

/** Shown in place of the money actions until the unconfirmed entry is sent or discarded. */
export function SubmissionPanel({ scope, record, onDone }: { scope: string; record: SavedSubmission; onDone: () => Promise<unknown> }) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const online = useConnectivityStore((state) => state.online);
  const [dialog, setDialog] = useState<'send' | 'discard'>();
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState('');
  const sendOnce = useSendOnce();
  const run = (work: () => Promise<string>) => {
    setDialog(undefined);
    if (mutationRefusedOffline(online)) {
      setProblem(t('ops.offline'));
      return;
    }
    setProblem('');
    sendOnce((done) => {
      setBusy(true);
      void work()
        .then((message) => showSuccess(message), (error) => setProblem(readClassified(error)?.message ?? t('error.body')))
        .then(onDone)
        .finally(() => { setBusy(false); done(); });
    });
  };
  return (
    <AppCard style={{ gap: space.md }}>
      <AppText weight="bold">{t('submission.title')}</AppText>
      <AppText muted>{t('submission.intro')}</AppText>
      <AppText weight="semibold">{`${record.title}\n${record.summary}`}</AppText>
      {problem ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{problem}</AppText> : null}
      <AppButton label={t('submission.send')} loading={busy} onPress={() => setDialog('send')} />
      <AppButton label={t('submission.discard')} variant="secondary" disabled={busy} onPress={() => setDialog('discard')} />
      <ConfirmationDialog
        visible={dialog !== undefined}
        title={t(dialog === 'discard' ? 'submission.discard' : 'submission.send')}
        body={`${t(dialog === 'discard' ? 'submission.discardConfirm' : 'submission.sendConfirm')}\n\n${record.title}\n${record.summary}`}
        tone={dialog === 'discard' ? 'danger' : 'primary'}
        onCancel={() => setDialog(undefined)}
        onConfirm={() => run(dialog === 'discard'
          ? async () => t((await discardSubmission(scope)) === 'posted' ? 'submission.wasPosted' : 'submission.discarded')
          : async () => { await resendSubmission(scope); return t('common.saved'); })}
      />
    </AppCard>
  );
}
