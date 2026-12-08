import { useEffect, useRef, useState } from 'react';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { shouldEndSession } from '@/api/errors';
import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppInput, type AppInputHandle } from '@/components/AppInput';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { DateField } from '@/components/DateField';
import { ErrorState } from '@/components/ErrorState';
import { RequiredCheck } from '@/components/FieldParts';
import { InfoNote } from '@/components/InfoNote';
import { MoreSection } from '@/components/MoreSection';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { showSuccess } from '@/components/Toast';
import { RecordPicker } from '@/features/accounting/RecordPicker';
import { AttachmentField } from '@/features/documents/AttachmentField';
import type { PickedDocument } from '@/features/documents/privateFile';
import { useUploadOnce } from '@/features/documents/useUploadOnce';
import { asRecord } from '@/features/masters/contract';
import { loadDropdowns } from '@/features/masters/masterApi';
import { OfflineEntryScreen } from '@/features/offline/OfflineEntryScreen';
import { CategoryShortcuts } from '@/features/operations/CategoryShortcuts';
import { canEnterExpenses, mutationRefusedOffline, stripDriverTree, textOf } from '@/features/operations/contract';
import { readClassified } from '@/features/operations/operationsApi';
import { useCategoryUsage } from '@/features/operations/categoryUsage';
import { useCurrentTrip } from '@/features/operations/useCurrentTrip';
import { useSendOnce } from '@/features/shared/useSendOnce';
import { useServerErrors } from '@/features/shared/useServerErrors';
import { problemText } from '@/features/shared/problem';
import { useUnsavedGuard } from '@/navigation/useUnsavedGuard';
import { tenantKey } from '@/session/identityBoundary';
import { useOperationRequest } from '@/session/useOperationRequest';
import { useTenantScope } from '@/session/useTenantScope';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { useSyncStore } from '@/sync/syncStore';
import { useTheme } from '@/theme/ThemeProvider';
import { layout } from '@/theme/tokens';
import { businessToday } from '@/utils/dates';

type Row = Record<string, unknown>;

/** Opened without a connection, a new entry goes to the encrypted queue. Decided once, so typing is never lost. */
export function ExpenseForm({ tripId, editId }: { tripId: string; editId?: number }) {
  const [offline] = useState(() => !useConnectivityStore.getState().online);
  const queueable = useSyncStore((state) => state.available === true && state.bootstrap !== null);
  if (editId) {
    return <EditExpense id={editId} />;
  }
  return offline && queueable ? <OfflineEntryScreen action="expense" initialTripId={tripId} /> : <ExpenseFields tripId={tripId} />;
}

function EditExpense({ id }: { id: number }) {
  const { t } = useTranslation();
  const { userId, companyId, role, authenticated } = useTenantScope();
  const entry = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'expenses', 'edit', id),
    enabled: authenticated,
    gcTime: 0,
    retry: false,
    queryFn: async ({ signal }) => {
      const response = await api.request<Row>({ method: 'GET', path: `/trip-expenses/${id}`, signal });
      const record = asRecord(stripDriverTree(response.data.trip_expense, role));
      if (!record) throw new Error('missing entry');
      return record;
    },
  });
  const header = { title: t('entry.editExpense'), fallback: '/(app)/expenses' as const, icon: 'expense' as const };
  if (entry.isError) return <AppScreen header={header}><ErrorState onRetry={() => { void entry.refetch(); }} /></AppScreen>;
  if (!entry.data) return <AppScreen header={header}><SkeletonLoader variant="detail" /></AppScreen>;
  return <ExpenseFields tripId="" entry={entry.data} />;
}

const trimZeros = (value: string) => (value.includes('.') ? value.replace(/\.?0+$/, '') : value);

function ExpenseFields({ tripId, entry }: { tripId: string; entry?: Row }) {
  const { t } = useTranslation();
  const router = useRouter();
  const { colors } = useTheme();
  const client = useQueryClient();
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const online = useConnectivityStore((state) => state.online);
  const editing = entry !== undefined;
  const locked = entry?.locked === true;
  const initial = (key: string) => (entry ? textOf(entry, key) : '');
  const options = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'masters-dropdowns'),
    enabled: authenticated,
    queryFn: ({ signal }) => loadDropdowns(signal),
    retry: false,
  });
  const today = businessToday();
  const [categoryId, setCategoryId] = useState(initial('expense_category_id'));
  const [tripChoice, setTripChoice] = useState<string | null>(entry ? initial('trip_id') : null);
  const [amount, setAmount] = useState(trimZeros(initial('amount')));
  const [date, setDate] = useState(initial('expense_date') || today);
  const [name, setName] = useState(initial('expense_name'));
  const [description, setDescription] = useState(initial('expense_description'));
  const [loadId, setLoadId] = useState('');
  const [notes, setNotes] = useState(initial('notes'));
  const [correction, setCorrection] = useState('');
  const [file, setFile] = useState<PickedDocument | null>(null);
  const [notice, setNotice] = useState('');
  const current = useCurrentTrip(role === 'driver' ? undefined : '');
  const trip = tripChoice ?? (tripId || current?.id || '');
  const [submitOperation, startNewOperation] = useOperationRequest();
  const [uploadOnce, forgetUpload] = useUploadOnce();
  const [reading, setReading] = useState(false);
  const amountRef = useRef<AppInputHandle>(null);
  const usage = useCategoryUsage();
  const { load: loadUsage } = usage;
  useEffect(() => {
    void loadUsage(companyId);
  }, [loadUsage, companyId]);
  const dirty = editing
    ? categoryId !== initial('expense_category_id') || amount !== trimZeros(initial('amount')) || date !== initial('expense_date')
      || name !== initial('expense_name') || description !== initial('expense_description') || notes !== initial('notes') || correction !== '' || file !== null
    : [categoryId, amount, name, description, loadId, notes].some((value) => value !== '') || date !== today || (tripChoice !== null && tripChoice !== tripId) || file !== null;
  const guard = useUnsavedGuard(dirty);
  const sendOnce = useSendOnce();
  const save = useMutation({
    mutationFn: async () => {
      let receipt: string | undefined;
      if (file) {
        const uploaded = await uploadOnce('/attachments', file, { purpose: 'expense_receipt', attachable_type: 'trip_expense' });
        const attachment = asRecord(uploaded.attachment);
        receipt = attachment ? String(attachment.id) : undefined;
      }
      const body: Record<string, string> = { expense_category_id: categoryId, amount: amount.trim(), expense_date: date.trim() };
      if (name.trim() || editing) body.expense_name = name.trim();
      if (description.trim() || editing) body.expense_description = description.trim();
      if (notes.trim() || editing) body.notes = notes.trim();
      if (receipt) body.receipt_attachment_id = receipt;
      if (editing) {
        if (correction.trim()) body.correction_reason = correction.trim();
        return submitOperation({ method: 'PATCH', path: `/trip-expenses/${textOf(entry, 'id')}`, body });
      }
      body.trip_id = trip;
      if (loadId.trim()) body.trip_load_id = loadId.trim();
      return submitOperation({ method: 'POST', path: role === 'driver' ? '/driver/trip-expenses' : '/trip-expenses', body });
    },
    onSuccess: async () => {
      startNewOperation();
      forgetUpload();
      if (!editing) usage.used(companyId, options.data?.expense_categories?.find((item) => String(item.id) === categoryId)?.code);
      for (const key of ['expenses', 'expense', 'trips', 'trip-report', 'trip-settlement', 'advance-settlement', 'trip-entries', 'reports']) {
        await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, key) });
      }
      showSuccess(t('common.saved'));
      guard.leave(() => router.back());
    },
  });
  const fieldError = useServerErrors(save.error, {
    expense_category_id: categoryId, amount, expense_date: date, expense_name: name, expense_description: description, notes,
  });
  // These two system categories are refused by the server without their own field, so it sits beside them.
  const code = options.data?.expense_categories?.find((item) => String(item.id) === categoryId)?.code;
  const needsName = code === 'other_driver';
  const needsDescription = code === 'roadside_garage';
  const nameInput = <AppInput required={needsName} label={t('ops.expenseName')} error={fieldError('expense_name')} value={name} onChangeText={setName} editable={!locked} />;
  const descriptionInput = <AppInput required={needsDescription} label={t('ops.description')} error={fieldError('expense_description')} value={description} onChangeText={setDescription} editable={!locked} />;
  const header = { title: editing ? t('entry.editExpense') : t('ops.addExpense'), fallback: '/(app)/expenses' as const, icon: 'expense' as const };
  const decided = editing && role === 'driver' && initial('approval_status') !== 'pending';
  if (!authenticated || !canEnterExpenses(permissions) || decided) {
    return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  }
  const classified = readClassified(save.error);
  const labels: Record<string, string> = {
    expense_category_id: t('ops.category'), amount: t('entry.howMuch'), expense_date: t('entry.date'),
    expense_name: t('ops.expenseName'), expense_description: t('ops.description'), notes: t('ops.notes'),
  };
  const problem = notice || (classified && !shouldEndSession(classified) ? problemText(classified, labels, fieldError) : '');
  const submit = () => {
    if (mutationRefusedOffline(online)) {
      setNotice(t('ops.offline'));
      return;
    }
    if (!trip || !categoryId || !amount.trim() || !date.trim() || (needsName && !name.trim()) || (needsDescription && !description.trim())) {
      setNotice(t('validation.required'));
      return;
    }
    setNotice('');
    sendOnce((done) => save.mutate(undefined, { onSettled: done }));
  };
  return (
    <RequiredCheck notice={notice}>
    <AppScreen
      scroll
      header={header}
      footer={locked ? undefined : (
        <>
          {problem ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{problem}</AppText> : null}
          <AppButton label={editing ? t('entry.saveChange') : t('ops.save')} trailing="›" loading={save.isPending || reading} onPress={submit} />
        </>
      )}
    >
      {locked ? <InfoNote text={t('entry.lockedNote')} /> : null}
      <AppCard style={{ gap: layout.stackGap }}>
        {editing ? null : <RecordPicker required source="trip" label={t('entry.trip')} value={trip} onChange={(id) => { setTripChoice(id); setLoadId(''); }} />}
        <CategoryShortcuts categories={options.data?.expense_categories ?? []} value={categoryId} onChange={locked ? () => undefined : setCategoryId} onPicked={() => { if (!amount) setTimeout(() => amountRef.current?.focus(), 250); }} error={fieldError('expense_category_id')} />
        <AppInput ref={amountRef} required label={t('entry.howMuch')} error={fieldError('amount')} value={amount} onChangeText={setAmount} keyboardType="decimal-pad" editable={!locked} />
        {needsName ? nameInput : null}
        {needsDescription ? descriptionInput : null}
        <DateField required label={t('entry.date')} error={fieldError('expense_date')} value={date} onChange={(value) => setDate(value || today)} clearable={false} disabled={locked} />
        {editing && !locked ? <AppInput label={t('entry.whyChange')} value={correction} onChangeText={setCorrection} /> : null}
      </AppCard>
      {locked ? null : (
        <AppCard style={{ gap: layout.stackGap }}>
          <AttachmentField file={file} onChange={setFile} onBusyChange={setReading} />
        </AppCard>
      )}
      <MoreSection label={t('entry.moreDetails')} forceOpen={Boolean(fieldError('notes'))} summary={[needsName ? '' : name, needsDescription ? '' : description, notes].filter(Boolean).join(' · ')}>
        {needsName ? null : nameInput}
        {needsDescription ? null : descriptionInput}
        {editing ? null : <RecordPicker source="load" parentId={trip} label={t('ops.loadOptional')} value={loadId} onChange={setLoadId} />}
        <AppInput label={t('ops.notes')} error={fieldError('notes')} value={notes} onChangeText={setNotes} editable={!locked} />
      </MoreSection>
      {guard.dialog}
    </AppScreen>
    </RequiredCheck>
  );
}
