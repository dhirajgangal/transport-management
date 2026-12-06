import { RequiredCheck } from '@/components/FieldParts';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery } from '@tanstack/react-query';

import { shouldEndSession } from '@/api/errors';
import { AppButton } from '@/components/AppButton';
import { AppInput } from '@/components/AppInput';
import { AppText } from '@/components/AppText';
import { BottomSheet } from '@/components/BottomSheet';
import { ConfirmationDialog } from '@/components/ConfirmationDialog';
import { loadSubmission, sendSubmission } from '@/features/shared/savedSubmission';
import { DateField } from '@/components/DateField';
import { SelectInput } from '@/components/SelectInput';
import { showSuccess } from '@/components/Toast';
import { loadRows } from '@/features/accounting/accountingApi';
import { readableDate } from '@/features/masters/presentation';
import { mutationRefusedOffline, textOf } from '@/features/operations/contract';
import { readClassified } from '@/features/operations/operationsApi';
import { useSendOnce } from '@/features/shared/useSendOnce';
import { tenantKey } from '@/session/identityBoundary';
import { useOperationRequest } from '@/session/useOperationRequest';
import { useTenantScope } from '@/session/useTenantScope';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useTheme } from '@/theme/ThemeProvider';

export type ActionField = {
  key: string;
  label: string;
  type: 'amount' | 'date' | 'account' | 'text' | 'choice';
  options?: { id: string; label: string }[];
  initial?: string;
  optional?: boolean;
  /** A number that is not rupees, such as an odometer reading. */
  money?: boolean;
};

/** One POST the user fills in and confirms: an approval, a posting or a payment. */
export type SheetAction = {
  title: string;
  path: string;
  /** An edit to an existing record; saved money entries are always POSTs. */
  method?: 'PATCH';
  fields?: ActionField[];
  note?: string;
  /** Sent with whatever the user typed; empty optional fields are left out. */
  extra?: Record<string, unknown>;
  danger?: boolean;
  /** Money entries name their record here and are saved on the device before they are sent. */
  saved?: string;
};

export function ActionSheet({ action, onClose, onDone }: { action: SheetAction | null; onClose: () => void; onDone: () => Promise<unknown> }) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const locale = usePreferenceStore((state) => state.locale);
  const { userId, companyId, authenticated } = useTenantScope();
  const online = useConnectivityStore((state) => state.online);
  const [typed, setTyped] = useState<Record<string, string>>({});
  const [confirming, setConfirming] = useState(false);
  const [notice, setNotice] = useState('');
  // Held here, not per opening, so a lost answer is retried under the same key.
  const [submit, startNew] = useOperationRequest();
  const sendOnce = useSendOnce();
  const fields = action?.fields ?? [];
  const accounts = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'payment-accounts'),
    enabled: authenticated && fields.some((field) => field.type === 'account'),
    queryFn: ({ signal }) => loadRows('/accounting/payment-accounts', 'payment_accounts', signal),
    retry: false,
  });
  const accountChoices = (accounts.data ?? []).map((row) => ({ id: String(row.id), label: textOf(row, 'name') }));
  const valueOf = (field: ActionField) => (typed[field.key] ?? field.initial ?? '').trim();
  const rows = () => fields.filter((field) => valueOf(field)).map((field) => ({
    label: field.label,
    value: field.type === 'account'
      ? accountChoices.find((choice) => choice.id === valueOf(field))?.label ?? valueOf(field)
      : field.type === 'choice' ? field.options?.find((choice) => choice.id === valueOf(field))?.label ?? valueOf(field)
        : field.type === 'amount' && field.money !== false ? `₹${valueOf(field)}` : field.type === 'date' ? readableDate(valueOf(field), locale) : valueOf(field),
  }));
  const reset = () => {
    setTyped({});
    setNotice('');
    setConfirming(false);
  };
  const save = useMutation({
    mutationFn: async (current: SheetAction) => {
      const body: Record<string, unknown> = { ...current.extra };
      for (const field of current.fields ?? []) {
        const value = valueOf(field);
        if (value) body[field.key] = field.type === 'account' ? Number(value) : value;
      }
      if (!current.saved) return submit({ method: current.method ?? 'POST', path: current.path, body });
      return sendSubmission(current.saved, { path: current.path, body, title: current.title, summary: rows().map((row) => `${row.label}: ${row.value}`).join('\n') });
    },
    onSuccess: async () => {
      startNew();
      reset();
      onClose();
      showSuccess(t('common.saved'));
      await onDone();
    },
    // The records may have moved on, for example someone else already decided.
    onError: (_error, current) => {
      void onDone();
      // An unconfirmed entry is now shown on the screen behind, with its own actions.
      if (current.saved) void loadSubmission(current.saved).then((record) => { if (record) close(); });
    },
  });
  if (!action) return null;
  const failure = readClassified(save.error);
  const problem = notice || (failure && !shouldEndSession(failure) ? failure.message : '');
  const close = () => {
    reset();
    save.reset();
    onClose();
  };
  const review = () => {
    if (mutationRefusedOffline(online)) {
      setNotice(t('ops.offline'));
      return;
    }
    if (fields.some((field) => !field.optional && !valueOf(field))) {
      setNotice(t('validation.required'));
      return;
    }
    setNotice('');
    setConfirming(true);
  };
  return (
    <RequiredCheck notice={notice}>
    <BottomSheet
      visible
      title={action.title}
      onClose={close}
      footer={
        <>
          {problem ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{problem}</AppText> : null}
          <AppButton label={action.title} variant={action.danger ? 'danger' : 'primary'} loading={save.isPending} onPress={review} />
        </>
      }
    >
      {action.note ? <AppText muted>{action.note}</AppText> : null}
      {fields.map((field) => {
        const value = typed[field.key] ?? field.initial ?? '';
        const change = (next: string) => setTyped((current) => ({ ...current, [field.key]: next }));
        if (field.type === 'date') return <DateField required={!field.optional} key={field.key} label={field.label} value={value} onChange={change} />;
        if (field.type === 'account') return <SelectInput required={!field.optional} key={field.key} label={field.label} value={value} onChange={change} options={accountChoices} />;
        if (field.type === 'choice') return <SelectInput required={!field.optional} key={field.key} label={field.label} value={value} onChange={change} options={field.options ?? []} />;
        return <AppInput required={!field.optional} key={field.key} label={field.label} value={value} onChangeText={change} keyboardType={field.type === 'amount' ? 'decimal-pad' : 'default'} />;
      })}
      <ConfirmationDialog
        visible={confirming}
        title={action.title}
        body={action.note}
        tone={action.danger ? 'danger' : 'primary'}
        rows={rows()}
        onCancel={() => setConfirming(false)}
        onConfirm={() => {
          setConfirming(false);
          sendOnce((done) => save.mutate(action, { onSettled: done }));
        }}
      />
    </BottomSheet>
    </RequiredCheck>
  );
}
