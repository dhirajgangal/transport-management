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
import { FinancialSummaryCard } from '@/components/FinancialSummaryCard';
import { InfoNote } from '@/components/InfoNote';
import { GroupedRow, ListItem } from '@/components/ListItem';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SelectInput } from '@/components/SelectInput';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { showSuccess } from '@/components/Toast';
import { AttachmentField } from '@/features/documents/AttachmentField';
import { documentForm, sharePrivateAttachment, type PickedDocument } from '@/features/documents/privateFile';
import { asRecord } from '@/features/masters/contract';
import { loadDropdowns } from '@/features/masters/masterApi';
import { readableDate } from '@/features/masters/presentation';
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
import { useConnectivityStore } from '@/stores/connectivityStore';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useTheme } from '@/theme/ThemeProvider';
import { layout, space } from '@/theme/tokens';
import { formatInr } from '@/utils/money';

export function ExpenseList() {
  const { t } = useTranslation();
  const router = useRouter();
  const { colors } = useTheme();
  const locale = usePreferenceStore((state) => state.locale);
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const allowed = authenticated && (canEnterExpenses(permissions) || role === 'owner' || role === 'office_staff');
  const read = useEntryRead(allowed, userId, companyId, role, 'expenses');
  const list = useInfiniteQuery({
    ...read,
    initialPageParam: 1,
    queryFn: ({ pageParam, signal }) => loadExpenses(role, pageParam, signal),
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
    <AppScreen header={header} padded={false} footer={canEnter ? <AppButton label={t('ops.addExpense')} trailing="›" onPress={openNew} /> : undefined}>
      <FlatList
        data={items}
        keyExtractor={(item) => String(item.id)}
        refreshControl={<RefreshControl refreshing={list.isRefetching && !list.isFetchingNextPage} onRefresh={() => { void list.refetch(); }} tintColor={colors.primary} colors={[colors.primary]} />}
        contentContainerStyle={{ padding: layout.screenPadding }}
        ListHeaderComponent={
          <View style={{ gap: layout.stackGap }}>
            {error?.kind === 'forbidden' ? <PermissionDeniedState /> : null}
            {error && error.kind !== 'forbidden' ? <ErrorState onRetry={() => { void list.refetch(); }} /> : null}
            {list.isLoading ? <SkeletonLoader /> : null}
            {list.isSuccess && items.length === 0 ? (
              <EmptyState icon="expense" title={t('ops.emptyTitle')} body={t('ops.emptyBody')} action={canEnter ? { label: t('ops.addExpense'), onPress: openNew } : undefined} />
            ) : null}
          </View>
        }
        renderItem={({ item, index }) => (
          <GroupedRow index={index} count={items.length}>
            <ListItem
              icon="expense"
              title={nameOf('expense_categories', item.expense_category_id) || textOf(item, 'expense_name') || t('ops.expense')}
              subtitle={[readableDate(textOf(item, 'expense_date'), locale), valueLabel(t, textOf(item, 'allocation_scope') || 'trip')].filter(Boolean).join(' · ')}
              right={<AppText weight="semibold" tabular>{formatInr(textOf(item, 'amount'))}</AppText>}
              onPress={() => router.push(`/(app)/expenses/${String(item.id)}`)}
            />
          </GroupedRow>
        )}
        ListFooterComponent={list.hasNextPage ? <View style={{ paddingTop: space.md }}><AppButton label={t('ops.loadMore')} variant="secondary" loading={list.isFetchingNextPage} onPress={() => { void list.fetchNextPage(); }} /></View> : undefined}
      />
    </AppScreen>
  );
}

export function ExpenseForm({ tripId }: { tripId: string }) {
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
  const guard = useUnsavedGuard(trip !== tripId || [categoryId, amount, date, name, description, loadId, notes].some((value) => value !== '') || file !== null);
  const sendOnce = useSendOnce();
  const save = useMutation({
    mutationFn: async () => {
      let receipt: string | undefined;
      if (file) {
        const uploaded = await api.request<Record<string, unknown>>({
          method: 'POST',
          path: '/attachments',
          formData: documentForm(file, { purpose: 'expense_receipt', attachable_type: 'trip_expense' }),
        });
        const attachment = asRecord(uploaded.data.attachment);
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
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'expenses') });
      showSuccess(t('common.saved'));
      guard.leave(() => router.back());
    },
  });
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
    if (!trip || !categoryId || !amount.trim() || !date.trim()) {
      setNotice(t('validation.required'));
      return;
    }
    setNotice('');
    sendOnce((done) => save.mutate(undefined, { onSettled: done }));
  };
  const categories = (options.data?.expense_categories ?? []).map((item) => ({ id: String(item.id), label: item.label }));
  return (
    <AppScreen
      scroll
      header={header}
      footer={
        <>
          {problem ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{problem}</AppText> : null}
          <AppButton label={t('ops.save')} trailing="›" loading={save.isPending} onPress={submit} />
        </>
      }
    >
      <InfoNote text={t('ops.parentExpense')} />
      <AppCard style={{ gap: layout.stackGap }}>
        <AppInput label={t('ops.tripNumberId')} value={trip} onChangeText={setTrip} keyboardType="number-pad" helper={tripId && trip === tripId ? t('driver.tripPrefilled') : undefined} />
        {role === 'driver' ? <CategoryShortcuts categories={options.data?.expense_categories ?? []} value={categoryId} onChange={setCategoryId} /> : null}
        <SelectInput label={t('ops.category')} value={categoryId} onChange={setCategoryId} options={categories} />
        <AppInput label={t('ops.amount')} value={amount} onChangeText={setAmount} keyboardType="decimal-pad" />
        <DateField label={t('ops.entryDate')} value={date} onChange={setDate} />
      </AppCard>
      <AppCard style={{ gap: layout.stackGap }}>
        <AppInput label={t('ops.expenseName')} value={name} onChangeText={setName} />
        <AppInput label={t('ops.description')} value={description} onChangeText={setDescription} />
        <AppInput label={t('ops.loadOptional')} value={loadId} onChangeText={setLoadId} keyboardType="number-pad" />
        <AppInput label={t('ops.notes')} value={notes} onChangeText={setNotes} />
        <AttachmentField file={file} onChange={setFile} />
      </AppCard>
      {guard.dialog}
    </AppScreen>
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
  return (
    <AppScreen scroll header={header}>
      <FinancialSummaryCard
        artwork={false}
        label={nameOf('expense_categories', row.expense_category_id) || t('ops.amount')}
        value={formatInr(textOf(row, 'amount'))}
        note={readableDate(textOf(row, 'expense_date'), locale)}
      />
      <AppCard>
        <FactRows
          facts={[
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
    </AppScreen>
  );
}
