import { useState } from 'react';
import { FlatList, Pressable, RefreshControl, ScrollView, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { shouldEndSession } from '@/api/errors';
import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppInput } from '@/components/AppInput';
import { AppText } from '@/components/AppText';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { LoadingState } from '@/components/LoadingState';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { documentForm, pickPrivateDocument, sharePrivateAttachment, type PickedDocument } from '@/features/documents/privateFile';
import { asRecord } from '@/features/masters/contract';
import { loadDropdowns } from '@/features/masters/masterApi';
import { ChoiceChips } from '@/features/operations/ChoiceChips';
import { canEnterExpenses, clientUuidOrOmit, mutationRefusedOffline, newIdempotencyKey, stripDriverTree, textOf } from '@/features/operations/contract';
import { loadExpenses, readClassified } from '@/features/operations/operationsApi';
import { useEntryRead } from '@/features/operations/useEntryRead';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { useTheme } from '@/theme/ThemeProvider';
import { radius } from '@/theme/tokens';
import { formatInr } from '@/utils/money';

export function ExpenseList() {
  const { t } = useTranslation();
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const { colors } = useTheme();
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
  if (!allowed) {
    return <View style={{ flex: 1, backgroundColor: colors.background, padding: 18, paddingTop: insets.top + 12 }}><PermissionDeniedState onBack={() => router.back()} /></View>;
  }
  const data = read.enabled && !list.isError ? list.data : undefined;
  const items = data?.pages.flatMap((page) => page.items) ?? [];
  const error = readClassified(list.error);
  return (
    <View style={{ flex: 1, backgroundColor: colors.background }}>
      <FlatList
        data={items}
        keyExtractor={(item) => String(item.id)}
        refreshControl={<RefreshControl refreshing={list.isRefetching} onRefresh={() => { void list.refetch(); }} tintColor={colors.primary} />}
        contentContainerStyle={{ padding: 18, paddingTop: insets.top + 12, paddingBottom: 28 + insets.bottom, gap: 12 }}
        ListHeaderComponent={
          <View style={{ gap: 12 }}>
            <AppText weight="bold" style={{ fontSize: 28 }}>{t('ops.expensesTitle')}</AppText>
            {typeof data?.pages[0]?.total === 'number' ? <AppText muted>{String(data.pages[0].total)}</AppText> : null}
            {error?.kind === 'forbidden' ? <PermissionDeniedState /> : null}
            {error && error.kind !== 'forbidden' ? <ErrorState onRetry={() => { void list.refetch(); }} /> : null}
            {list.isLoading ? <LoadingState /> : null}
            {!list.isLoading && items.length === 0 && !error ? <EmptyState title={t('ops.emptyTitle')} body={t('ops.emptyBody')} /> : null}
          </View>
        }
        renderItem={({ item }) => (
          <Pressable accessibilityRole="button" onPress={() => router.push(`/(app)/expenses/${String(item.id)}`)} style={{ backgroundColor: colors.card, borderRadius: radius.card, borderWidth: 1, borderColor: colors.line, padding: 16, gap: 4 }}>
            <AppText weight="bold">{formatInr(textOf(item, 'amount'))}</AppText>
            <AppText muted>{textOf(item, 'expense_date')} • {textOf(item, 'allocation_scope') || 'trip'}</AppText>
          </Pressable>
        )}
        ListFooterComponent={list.hasNextPage ? <AppButton label={t('ops.loadMore')} variant="secondary" onPress={() => { void list.fetchNextPage(); }} /> : undefined}
      />
      {canEnterExpenses(permissions) ? (
        <View style={{ padding: 18, paddingBottom: 12 }}>
          <AppButton label={t('ops.addExpense')} onPress={() => router.push('/(app)/expenses/new')} />
        </View>
      ) : null}
    </View>
  );
}

export function ExpenseForm({ tripId }: { tripId: string }) {
  const { t } = useTranslation();
  const router = useRouter();
  const insets = useSafeAreaInsets();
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
  const [idempotencyKey, setIdempotencyKey] = useState(newIdempotencyKey);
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
      const uuid = clientUuidOrOmit(idempotencyKey);
      const body: Record<string, string> = {
        trip_id: trip,
        expense_category_id: categoryId,
        amount: amount.trim(),
        expense_date: date.trim(),
      };
      if (uuid) body.client_uuid = uuid;
      if (name.trim()) body.expense_name = name.trim();
      if (description.trim()) body.expense_description = description.trim();
      if (loadId.trim()) body.trip_load_id = loadId.trim();
      if (notes.trim()) body.notes = notes.trim();
      if (receipt) body.receipt_attachment_id = receipt;
      return api.request({ method: 'POST', path: role === 'driver' ? '/driver/trip-expenses' : '/trip-expenses', body, idempotencyKey });
    },
    onSuccess: async () => {
      setIdempotencyKey(newIdempotencyKey());
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'expenses') });
      router.back();
    },
  });
  if (!authenticated || !canEnterExpenses(permissions)) {
    return <View style={{ flex: 1, backgroundColor: colors.background, padding: 18, paddingTop: insets.top + 12 }}><PermissionDeniedState onBack={() => router.back()} /></View>;
  }
  const classified = readClassified(save.error);
  return (
    <ScrollView keyboardShouldPersistTaps="handled" style={{ flex: 1, backgroundColor: colors.background }} contentContainerStyle={{ padding: 18, paddingTop: insets.top + 12, paddingBottom: 28 + insets.bottom, gap: 12 }}>
      <AppText weight="bold" style={{ fontSize: 28 }}>{t('ops.addExpense')}</AppText>
      <AppText muted>{t('ops.parentExpense')}</AppText>
      <AppInput label={t('ops.tripsTitle')} value={trip} onChangeText={setTrip} keyboardType="number-pad" />
      {classified && !shouldEndSession(classified) ? <AppText style={{ color: colors.error }}>{classified.message}</AppText> : null}
      {notice ? <AppText style={{ color: colors.error }}>{notice}</AppText> : null}
      <AppText weight="semibold">{t('ops.category')}</AppText>
      <ChoiceChips value={categoryId} onChange={setCategoryId} options={(options.data?.expense_categories ?? []).map((item) => ({ id: String(item.id), label: item.label }))} />
      <AppInput label={t('ops.amount')} value={amount} onChangeText={setAmount} keyboardType="decimal-pad" />
      <AppInput label={t('ops.entryDate')} value={date} onChangeText={setDate} placeholder={t('ops.dateHint')} autoCapitalize="none" />
      <AppInput label={t('ops.expenseName')} value={name} onChangeText={setName} />
      <AppInput label={t('ops.description')} value={description} onChangeText={setDescription} />
      <AppInput label={t('ops.loadOptional')} value={loadId} onChangeText={setLoadId} keyboardType="number-pad" />
      <AppInput label={t('ops.notes')} value={notes} onChangeText={setNotes} />
      <AppButton label={file ? t('ops.photoPicked') : t('ops.photo')} variant="secondary" onPress={() => { void pickPrivateDocument().then(setFile); }} />
      <AppButton label={t('ops.save')} disabled={save.isPending} onPress={() => {
        if (mutationRefusedOffline(online)) {
          setNotice(t('ops.offline'));
          return;
        }
        if (!trip || !categoryId || !amount.trim() || !date.trim()) {
          setNotice(t('validation.required'));
          return;
        }
        save.mutate();
      }} />
    </ScrollView>
  );
}

export function ExpenseDetail({ id }: { id: number }) {
  const { t } = useTranslation();
  const router = useRouter();
  const insets = useSafeAreaInsets();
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
  if (!allowed) {
    return <View style={{ flex: 1, backgroundColor: colors.background, padding: 18, paddingTop: insets.top + 12 }}><PermissionDeniedState onBack={() => router.back()} /></View>;
  }
  if (!read.enabled || entry.isLoading) return <View style={{ flex: 1, backgroundColor: colors.background, paddingTop: insets.top }}><LoadingState /></View>;
  const error = readClassified(entry.error);
  if (entry.isError || !entry.data) {
    if (error?.kind === 'forbidden' || error?.kind === 'not_found' || error?.kind === 'unauthenticated') {
      return <View style={{ flex: 1, backgroundColor: colors.background, padding: 18, paddingTop: insets.top + 12 }}><PermissionDeniedState onBack={() => router.back()} /></View>;
    }
    return <View style={{ flex: 1, backgroundColor: colors.background, padding: 18, paddingTop: insets.top + 12 }}><ErrorState onRetry={() => { void entry.refetch(); }} /></View>;
  }
  const receipt = textOf(entry.data, 'receipt_attachment_id');
  return (
    <ScrollView style={{ flex: 1, backgroundColor: colors.background }} contentContainerStyle={{ padding: 18, paddingTop: insets.top + 12, gap: 8 }}>
      <AppText weight="bold" style={{ fontSize: 28 }}>{t('ops.expensesTitle')}</AppText>
      <AppText>{formatInr(textOf(entry.data, 'amount'))}</AppText>
      <AppText muted>{textOf(entry.data, 'expense_date')}</AppText>
      <AppText>{textOf(entry.data, 'expense_name')}</AppText>
      <AppText>{textOf(entry.data, 'expense_description')}</AppText>
      <AppText muted>{t('ops.countedOnce')}</AppText>
      {receipt ? <AppButton label={t('ops.photo')} variant="secondary" onPress={() => { void sharePrivateAttachment(Number(receipt)); }} /> : null}
      <AppButton label={t('common.back')} variant="secondary" onPress={() => router.back()} />
    </ScrollView>
  );
}
