import { useFeatures } from '@/features/subscription/useFeatures';
import { RequiredCheck } from '@/components/FieldParts';
import { RecordPicker } from '@/features/accounting/RecordPicker';
import { useState } from 'react';
import { FlatList, RefreshControl, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { shouldEndSession } from '@/api/errors';
import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppInput } from '@/components/AppInput';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { DateField } from '@/components/DateField';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { FactRows } from '@/components/FactRows';
import { FilterBar } from '@/components/FilterBar';
import { FinancialSummaryCard } from '@/components/FinancialSummaryCard';
import { InfoNote } from '@/components/InfoNote';
import { GroupedRow, ListItem } from '@/components/ListItem';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SelectInput } from '@/components/SelectInput';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { showSuccess } from '@/components/Toast';
import { useUploadOnce } from '@/features/documents/useUploadOnce';
import { AttachmentField } from '@/features/documents/AttachmentField';
import { sharePrivateAttachment, type PickedDocument } from '@/features/documents/privateFile';
import { asRecord } from '@/features/masters/contract';
import { OfflineEntryScreen } from '@/features/offline/OfflineEntryScreen';
import { loadDropdowns } from '@/features/masters/masterApi';
import { readableDate } from '@/features/masters/presentation';
import { ApprovalBadge, ExpenseTotals } from '@/features/operations/expenseApproval';
import { ActionSheet, type SheetAction } from '@/features/shared/ActionSheet';
import { CategoryShortcuts } from '@/features/operations/CategoryShortcuts';
import { canEnterExpenses, mutationRefusedOffline, stripDriverTree, textOf } from '@/features/operations/contract';
import { loadExpenses, readClassified } from '@/features/operations/operationsApi';
import { useEntryNames } from '@/features/operations/useEntryNames';
import { useEntryRead } from '@/features/operations/useEntryRead';
import { valueLabel } from '@/features/shared/labels';
import { useSendOnce } from '@/features/shared/useSendOnce';
import { useUnsavedGuard } from '@/navigation/useUnsavedGuard';
import { tenantKey } from '@/session/identityBoundary';
import { useOperationRequest } from '@/session/useOperationRequest';
import { useTenantScope } from '@/session/useTenantScope';
import { useServerErrors } from '@/features/shared/useServerErrors';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useSyncStore } from '@/sync/syncStore';
import { useTheme } from '@/theme/ThemeProvider';
import { useRefreshColors } from '@/theme/useRefreshColors';
import { layout, space } from '@/theme/tokens';
import { formatInr } from '@/utils/money';

export function ExpenseList() {
  const { t } = useTranslation();
  const refreshColors = useRefreshColors();
  const router = useRouter();
  const locale = usePreferenceStore((state) => state.locale);
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const features = useFeatures();
  const allowed = authenticated && (canEnterExpenses(permissions) || role === 'owner' || role === 'office_staff');
  const read = useEntryRead(allowed, userId, companyId, role, 'expenses');
  const [status, setStatus] = useState('all');
  const list = useInfiniteQuery({
    ...read,
    queryKey: [...read.queryKey, status],
    initialPageParam: 1,
    queryFn: ({ pageParam, signal }) => loadExpenses(role, pageParam, signal, status === 'all' ? '' : status),
    getNextPageParam: (last) => (last.page < last.lastPage ? last.page + 1 : undefined),
    retry: false,
  });
  const nameOf = useEntryNames(allowed);
  const data = read.enabled && !list.isError ? list.data : undefined;
  const total = data?.pages[0]?.total;
  const header = {
    title: t('ops.expensesTitle'),
    subtitle: typeof total === 'number' ? t('ops.entryCount', { count: total }) : undefined,
    fallback: '/(app)/home' as const,
    icon: 'expense' as const,
  };
  if (!allowed) {
    return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  }
  const items = data?.pages.flatMap((page) => page.items) ?? [];
  const error = readClassified(list.error);
  const canEnter = canEnterExpenses(permissions);
  const openNew = () => router.push('/(app)/expenses/new');
  return (
    <AppScreen header={header} padded={false} footer={!canEnter ? undefined : features.allows('/expenses/new') ? <AppButton label={t('ops.addExpense')} trailing="›" onPress={openNew} /> : <InfoNote text={t('subscription.featureOff')} />}>
      <FlatList
        data={items}
        keyExtractor={(item) => String(item.id)}
        refreshControl={<RefreshControl {...refreshColors} refreshing={list.isRefetching && !list.isFetchingNextPage} onRefresh={() => { void list.refetch(); }} />}
        contentContainerStyle={{ padding: layout.screenPadding }}
        ListHeaderComponent={
          <View style={{ gap: layout.stackGap }}>
            <AppCard><ExpenseTotals /></AppCard>
            <FilterBar value={status} onChange={setStatus} options={[
              { id: 'all', label: t('expenseState.all') },
              { id: 'pending', label: t('expenseState.pending') },
              { id: 'approved', label: t('expenseState.approved') },
              { id: 'rejected', label: t('expenseState.rejected') },
            ]} />
            {error?.kind === 'forbidden' ? <PermissionDeniedState /> : null}
            {error && error.kind !== 'forbidden' ? <ErrorState onRetry={() => { void list.refetch(); }} /> : null}
            {list.isLoading ? <SkeletonLoader /> : null}
            {list.isSuccess && items.length === 0 ? (
              <EmptyState icon="expense" title={t('ops.emptyTitle')} body={t('ops.emptyBody')} />
            ) : null}
          </View>
        }
        renderItem={({ item, index }) => (
          <GroupedRow index={index} count={items.length}>
            <ListItem
              icon="expense"
              title={nameOf('expense_categories', item.expense_category_id) || textOf(item, 'expense_name') || t('ops.expense')}
              subtitle={[readableDate(textOf(item, 'expense_date'), locale), valueLabel(t, textOf(item, 'allocation_scope') || 'trip')].filter(Boolean).join(' · ')}
              right={
                <View style={{ alignItems: 'flex-end', gap: space.xs }}>
                  <AppText weight="semibold" tabular>{formatInr(textOf(item, 'amount'))}</AppText>
                  <ApprovalBadge status={textOf(item, 'approval_status')} />
                </View>
              }
              onPress={() => router.push(`/(app)/expenses/${String(item.id)}`)}
            />
          </GroupedRow>
        )}
        ListFooterComponent={list.hasNextPage ? <View style={{ paddingTop: space.md }}><AppButton label={t('ops.loadMore')} variant="secondary" loading={list.isFetchingNextPage} onPress={() => { void list.fetchNextPage(); }} /></View> : undefined}
      />
    </AppScreen>
  );
}

/** Opened without a connection, the entry goes to the encrypted queue. Decided once, so typing is never lost. */
export function ExpenseForm({ tripId }: { tripId: string }) {
  const [offline] = useState(() => !useConnectivityStore.getState().online);
  const queueable = useSyncStore((state) => state.available === true && state.bootstrap !== null);
  return offline && queueable ? <OfflineEntryScreen action="expense" initialTripId={tripId} /> : <OnlineExpenseForm {...{ tripId }} />;
}

function OnlineExpenseForm({ tripId }: { tripId: string }) {
  const { t } = useTranslation();
  const router = useRouter();
  const { colors } = useTheme();
  const client = useQueryClient();
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const online = useConnectivityStore((state) => state.online);
  const options = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'masters-dropdowns'),
    enabled: authenticated,
    queryFn: ({ signal }) => loadDropdowns(signal),
    retry: false,
  });
  const [categoryId, setCategoryId] = useState('');
  const [trip, setTrip] = useState(tripId);
  const [amount, setAmount] = useState('');
  const [date, setDate] = useState('');
  const [name, setName] = useState('');
  const [description, setDescription] = useState('');
  const [loadId, setLoadId] = useState('');
  const [notes, setNotes] = useState('');
  const [file, setFile] = useState<PickedDocument | null>(null);
  const [notice, setNotice] = useState('');
  const [submitOperation, startNewOperation] = useOperationRequest();
  const [uploadOnce, forgetUpload] = useUploadOnce();
  const [reading, setReading] = useState(false);
  const guard = useUnsavedGuard(trip !== tripId || [categoryId, amount, date, name, description, loadId, notes].some((value) => value !== '') || file !== null);
  const sendOnce = useSendOnce();
  const save = useMutation({
    mutationFn: async () => {
      let receipt: string | undefined;
      if (file) {
        const uploaded = await uploadOnce('/attachments', file, { purpose: 'expense_receipt', attachable_type: 'trip_expense' });
        const attachment = asRecord(uploaded.attachment);
        receipt = attachment ? String(attachment.id) : undefined;
      }
      const body: Record<string, string> = {
        trip_id: trip,
        expense_category_id: categoryId,
        amount: amount.trim(),
        expense_date: date.trim(),
      };
      if (name.trim()) body.expense_name = name.trim();
      if (description.trim()) body.expense_description = description.trim();
      if (loadId.trim()) body.trip_load_id = loadId.trim();
      if (notes.trim()) body.notes = notes.trim();
      if (receipt) body.receipt_attachment_id = receipt;
      return submitOperation({ method: 'POST', path: role === 'driver' ? '/driver/trip-expenses' : '/trip-expenses', body });
    },
    onSuccess: async () => {
      startNewOperation();
      forgetUpload();
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'expenses') });
      // The trip's totals are built from these entries, and its screen is still mounted underneath.
      for (const name of ['trip-report', 'trip-settlement', 'advance-settlement']) {
        await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, name) });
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
  const nameInput = <AppInput required={needsName} label={t('ops.expenseName')} error={fieldError('expense_name')} value={name} onChangeText={setName} />;
  const descriptionInput = <AppInput required={needsDescription} label={t('ops.description')} error={fieldError('expense_description')} value={description} onChangeText={setDescription} />;
  const header = { title: t('ops.addExpense'), fallback: '/(app)/expenses' as const, icon: 'expense' as const };
  if (!authenticated || !canEnterExpenses(permissions)) {
    return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  }
  const classified = readClassified(save.error);
  const problem = notice || (classified && !shouldEndSession(classified) ? classified.message : '');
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
  const categories = (options.data?.expense_categories ?? []).map((item) => ({ id: String(item.id), label: item.label }));
  return (
    <RequiredCheck notice={notice}>
    <AppScreen
      scroll
      header={header}
      footer={
        <>
          {problem ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{problem}</AppText> : null}
          <AppButton label={t('ops.save')} trailing="›" loading={save.isPending || reading} onPress={submit} />
        </>
      }
    >
      <InfoNote text={t('ops.parentExpense')} />
      <AppCard style={{ gap: layout.stackGap }}>
        <RecordPicker required source="trip" label={t('accounts.pick.trip')} value={trip} onChange={(id) => { setTrip(id); setLoadId(''); }} />
        {tripId && trip === tripId ? <AppText variant="caption" muted>{t('driver.tripPrefilled')}</AppText> : null}
        <CategoryShortcuts categories={options.data?.expense_categories ?? []} value={categoryId} onChange={setCategoryId} />
        <SelectInput required label={t('ops.category')} error={fieldError('expense_category_id')} value={categoryId} onChange={setCategoryId} options={categories} />
        {needsName ? nameInput : null}
        {needsDescription ? descriptionInput : null}
        <AppInput required label={t('ops.amount')} error={fieldError('amount')} value={amount} onChangeText={setAmount} keyboardType="decimal-pad" />
        <DateField required label={t('ops.entryDate')} error={fieldError('expense_date')} value={date} onChange={setDate} />
      </AppCard>
      <AppCard style={{ gap: layout.stackGap }}>
        {needsName ? null : nameInput}
        {needsDescription ? null : descriptionInput}
        <RecordPicker source="load" parentId={trip} label={t('ops.loadOptional')} value={loadId} onChange={setLoadId} />
        <AppInput label={t('ops.notes')} error={fieldError('notes')} value={notes} onChangeText={setNotes} />
        <AttachmentField file={file} onChange={setFile} onBusyChange={setReading} />
      </AppCard>
      {guard.dialog}
    </AppScreen>
    </RequiredCheck>
  );
}

export function ExpenseDetail({ id }: { id: number }) {
  const { t } = useTranslation();
  const router = useRouter();
  const locale = usePreferenceStore((state) => state.locale);
  const [photoFailed, setPhotoFailed] = useState(false);
  const { colors } = useTheme();
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const allowed = authenticated && (canEnterExpenses(permissions) || role === 'owner' || role === 'office_staff');
  const read = useEntryRead(allowed, userId, companyId, role, 'expense', id);
  const entry = useQuery({
    ...read,
    queryFn: async ({ signal }) => {
      const response = await api.request<Record<string, unknown>>({ method: 'GET', path: `/trip-expenses/${id}`, signal });
      return asRecord(stripDriverTree(response.data.trip_expense, role));
    },
    retry: false,
  });
  const nameOf = useEntryNames(allowed);
  const client = useQueryClient();
  const [action, setAction] = useState<SheetAction | null>(null);
  const header = { title: t('ops.expensesTitle'), fallback: '/(app)/expenses' as const, icon: 'expense' as const };
  const denied = <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  if (!allowed) {
    return denied;
  }
  if (!read.enabled || entry.isLoading) return <AppScreen header={header}><SkeletonLoader variant="detail" /></AppScreen>;
  const error = readClassified(entry.error);
  if (entry.isError || !entry.data) {
    if (error?.kind === 'forbidden' || error?.kind === 'not_found' || error?.kind === 'unauthenticated') {
      return denied;
    }
    return <AppScreen header={header}><ErrorState onRetry={() => { void entry.refetch(); }} /></AppScreen>;
  }
  const row = entry.data;
  const receipt = textOf(row, 'receipt_attachment_id');
  const state = textOf(row, 'approval_status');
  const decides = state === 'pending' && permissions.includes('expenses.manage');
  const refresh = async () => {
    await entry.refetch();
    for (const name of ['expenses', 'trip-report', 'trip-settlement', 'advance-settlement']) {
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, name) });
    }
  };
  return (
    <AppScreen scroll header={header}>
      <FinancialSummaryCard
        artwork={false}
        label={nameOf('expense_categories', row.expense_category_id) || t('ops.amount')}
        value={formatInr(textOf(row, 'amount'))}
        note={readableDate(textOf(row, 'expense_date'), locale)}
      />
      <ApprovalBadge status={state} />
      {state === 'pending' && !decides ? <InfoNote text={t('expenseState.awaiting')} /> : null}
      <AppCard>
        <FactRows
          facts={[
            { label: t('expenseState.reason'), value: textOf(row, 'rejection_reason') },
            { label: t('ops.expenseName'), value: textOf(row, 'expense_name') },
            { label: t('ops.description'), value: textOf(row, 'expense_description') },
            { label: t('ops.appliesTo'), value: valueLabel(t, textOf(row, 'allocation_scope')) },
            { label: t('ops.notes'), value: textOf(row, 'notes') },
          ]}
        />
      </AppCard>
      <InfoNote text={t('ops.countedOnce')} />
      {receipt ? <AppButton label={t('ops.photo')} icon="document" variant="secondary" onPress={() => { setPhotoFailed(false); void sharePrivateAttachment(Number(receipt)).catch(() => setPhotoFailed(true)); }} /> : null}
      {photoFailed ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{t('error.body')}</AppText> : null}
      {decides ? (
        <>
          <AppButton label={t('expenseState.approve')} onPress={() => setAction({
            title: t('expenseState.approve'), path: `/trip-expenses/${id}/approve`, note: formatInr(textOf(row, 'amount')),
          })} />
          <AppButton label={t('expenseState.reject')} variant="dangerSoft" onPress={() => setAction({
            title: t('expenseState.reject'), path: `/trip-expenses/${id}/reject`, note: formatInr(textOf(row, 'amount')), danger: true,
            fields: [{ key: 'reason', label: t('expenseState.reason'), type: 'text' }],
          })} />
        </>
      ) : null}
      <ActionSheet action={action} onClose={() => setAction(null)} onDone={refresh} />
    </AppScreen>
  );
}
