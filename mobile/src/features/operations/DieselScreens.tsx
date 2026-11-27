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
import { asRecord, collectionOf } from '@/features/masters/contract';
import { loadDropdowns } from '@/features/masters/masterApi';
import { documentForm, pickPrivateDocument, sharePrivateAttachment, type PickedDocument } from '@/features/documents/privateFile';
import { ChoiceChips } from '@/features/operations/ChoiceChips';
import { canEnterDiesel, clientUuidOrOmit, mutationRefusedOffline, newIdempotencyKey, stripDriverTree, textOf } from '@/features/operations/contract';
import { loadDiesel, readClassified } from '@/features/operations/operationsApi';
import { useEntryRead } from '@/features/operations/useEntryRead';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { useTheme } from '@/theme/ThemeProvider';
import { radius } from '@/theme/tokens';
import { formatInr } from '@/utils/money';

export function DieselList() {
  const { t } = useTranslation();
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const { colors } = useTheme();
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const allowed = authenticated && (canEnterDiesel(permissions) || role === 'owner' || role === 'office_staff');
  const read = useEntryRead(allowed, userId, companyId, role, 'diesel');
  const list = useInfiniteQuery({
    ...read,
    initialPageParam: 1,
    queryFn: ({ pageParam, signal }) => loadDiesel(role, pageParam, signal),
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
            <AppText weight="bold" style={{ fontSize: 28 }}>{t('ops.dieselTitle')}</AppText>
            {typeof data?.pages[0]?.total === 'number' ? <AppText muted>{String(data.pages[0].total)}</AppText> : null}
            {error?.kind === 'forbidden' ? <PermissionDeniedState /> : null}
            {error && error.kind !== 'forbidden' ? <ErrorState onRetry={() => { void list.refetch(); }} /> : null}
            {list.isLoading ? <LoadingState /> : null}
            {!list.isLoading && items.length === 0 && !error ? <EmptyState title={t('ops.emptyTitle')} body={t('ops.emptyBody')} /> : null}
          </View>
        }
        renderItem={({ item }) => (
          <Pressable accessibilityRole="button" onPress={() => router.push(`/(app)/diesel/${String(item.id)}`)} style={{ backgroundColor: colors.card, borderRadius: radius.card, borderWidth: 1, borderColor: colors.line, padding: 16, gap: 4 }}>
            <AppText weight="bold">{textOf(item, 'litres')} L</AppText>
            <AppText>{formatInr(textOf(item, 'amount'))}</AppText>
            <AppText muted>{textOf(item, 'filled_on')} • {textOf(item, 'payment_mode')}</AppText>
          </Pressable>
        )}
        ListFooterComponent={list.hasNextPage ? <AppButton label={t('ops.loadMore')} variant="secondary" onPress={() => { void list.fetchNextPage(); }} /> : undefined}
      />
      {canEnterDiesel(permissions) ? (
        <View style={{ padding: 18, paddingBottom: 12 }}>
          <AppButton label={t('ops.addDiesel')} onPress={() => router.push('/(app)/diesel/new')} />
        </View>
      ) : null}
    </View>
  );
}

export function DieselForm({ tripId }: { tripId: string }) {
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
  const vehicles = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'diesel-vehicles', role),
    queryFn: async ({ signal }) => {
      if ((options.data?.vehicles ?? []).length > 0) {
        return options.data?.vehicles ?? [];
      }
      const response = await api.request<Record<string, unknown>>({ method: 'GET', path: '/vehicles?per_page=100', signal });
      return collectionOf(response.data, 'vehicles').map((row) => ({ id: Number(row.id), label: textOf(row, 'registration_number') }));
    },
    enabled: authenticated && (options.isSuccess || role === 'driver'),
    retry: false,
  });
  const [vehicleId, setVehicleId] = useState('');
  const [pumpId, setPumpId] = useState('');
  const [litres, setLitres] = useState('');
  const [odometer, setOdometer] = useState('');
  const [filledOn, setFilledOn] = useState('');
  const [rate, setRate] = useState('');
  const [rateReason, setRateReason] = useState('');
  const [payment, setPayment] = useState('cash');
  const [fullTank, setFullTank] = useState('0');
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
          formData: documentForm(file, { purpose: 'diesel_receipt', attachable_type: 'diesel_entry' }),
        });
        const attachment = asRecord(uploaded.data.attachment);
        receipt = attachment ? String(attachment.id) : undefined;
      }
      const uuid = clientUuidOrOmit(idempotencyKey);
      const body: Record<string, string | boolean> = {
        vehicle_id: vehicleId,
        fuel_pump_id: pumpId,
        litres: litres.trim(),
        odometer_reading: odometer.trim(),
        payment_mode: payment,
        is_full_tank: fullTank === '1',
      };
      if (uuid) body.client_uuid = uuid;
      if (tripId) body.trip_id = tripId;
      if (filledOn) body.filled_on = filledOn;
      if (rate.trim() !== '') {
        body.rate_per_litre = rate.trim();
        body.rate_override_reason = rateReason.trim();
      }
      if (notes) body.notes = notes;
      if (receipt) body.receipt_attachment_id = receipt;
      return api.request({ method: 'POST', path: role === 'driver' ? '/driver/diesel-entries' : '/diesel-entries', body, idempotencyKey });
    },
    onSuccess: async () => {
      setIdempotencyKey(newIdempotencyKey());
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'diesel') });
      router.back();
    },
  });
  if (!authenticated || !canEnterDiesel(permissions)) {
    return <View style={{ flex: 1, backgroundColor: colors.background, padding: 18, paddingTop: insets.top + 12 }}><PermissionDeniedState onBack={() => router.back()} /></View>;
  }
  const classified = readClassified(save.error);
  return (
    <ScrollView keyboardShouldPersistTaps="handled" style={{ flex: 1, backgroundColor: colors.background }} contentContainerStyle={{ padding: 18, paddingTop: insets.top + 12, paddingBottom: 28 + insets.bottom, gap: 12 }}>
      <AppText weight="bold" style={{ fontSize: 28 }}>{t('ops.addDiesel')}</AppText>
      <AppText muted>{t('ops.rateOptional')}</AppText>
      {classified && !shouldEndSession(classified) ? <AppText style={{ color: colors.error }}>{classified.message}</AppText> : null}
      {notice ? <AppText style={{ color: colors.error }}>{notice}</AppText> : null}
      <AppText weight="semibold">{t('ops.vehicle')}</AppText>
      <ChoiceChips value={vehicleId} onChange={setVehicleId} options={(vehicles.data ?? []).map((item) => ({ id: String(item.id), label: item.label }))} />
      <AppText weight="semibold">{t('ops.pump')}</AppText>
      <ChoiceChips value={pumpId} onChange={setPumpId} options={(options.data?.fuel_pumps ?? []).map((item) => ({ id: String(item.id), label: item.label }))} />
      <AppInput label={t('ops.dieselLitres')} value={litres} onChangeText={setLitres} keyboardType="decimal-pad" />
      <AppInput label={t('ops.odometer')} value={odometer} onChangeText={setOdometer} keyboardType="decimal-pad" />
      <AppInput label={t('ops.entryDate')} value={filledOn} onChangeText={setFilledOn} placeholder={t('ops.dateHint')} autoCapitalize="none" />
      <AppInput label={t('ops.dieselRate')} value={rate} onChangeText={setRate} keyboardType="decimal-pad" />
      <AppInput label={t('ops.reason')} value={rateReason} onChangeText={setRateReason} />
      <ChoiceChips value={payment} onChange={setPayment} options={[{ id: 'cash', label: t('ops.cash') }, { id: 'credit', label: t('ops.credit') }]} />
      <ChoiceChips value={fullTank} onChange={setFullTank} options={[{ id: '0', label: t('ops.notFull') }, { id: '1', label: t('ops.full') }]} />
      <AppInput label={t('ops.notes')} value={notes} onChangeText={setNotes} />
      <AppButton label={file ? t('ops.photoPicked') : t('ops.photo')} variant="secondary" onPress={() => { void pickPrivateDocument().then(setFile); }} />
      <AppButton label={t('ops.save')} disabled={save.isPending} onPress={() => {
        if (mutationRefusedOffline(online)) {
          setNotice(t('ops.offline'));
          return;
        }
        if (!vehicleId || !pumpId || !litres.trim() || !odometer.trim()) {
          setNotice(t('validation.required'));
          return;
        }
        save.mutate();
      }} />
    </ScrollView>
  );
}

export function DieselDetail({ id }: { id: number }) {
  const { t } = useTranslation();
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const { colors } = useTheme();
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const allowed = authenticated && (canEnterDiesel(permissions) || role === 'owner' || role === 'office_staff');
  const read = useEntryRead(allowed, userId, companyId, role, 'diesel-entry', id);
  const entry = useQuery({
    ...read,
    queryFn: async ({ signal }) => {
      const response = await api.request<Record<string, unknown>>({ method: 'GET', path: `/diesel-entries/${id}`, signal });
      return asRecord(stripDriverTree(response.data.diesel_entry, role));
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
      <AppText weight="bold" style={{ fontSize: 28 }}>{t('ops.dieselTitle')}</AppText>
      <AppText>{textOf(entry.data, 'litres')} L</AppText>
      <AppText>{t('ops.dieselRate')} {formatInr(textOf(entry.data, 'rate_per_litre'))}</AppText>
      <AppText>{t('ops.amount')} {formatInr(textOf(entry.data, 'amount'))}</AppText>
      <AppText muted>{textOf(entry.data, 'filled_on')} • {textOf(entry.data, 'payment_mode')}</AppText>
      <AppText>{textOf(entry.data, 'is_full_tank') === 'true' ? t('ops.full') : t('ops.notFull')}</AppText>
      {receipt ? <AppButton label={t('ops.photo')} variant="secondary" onPress={() => { void sharePrivateAttachment(Number(receipt)); }} /> : null}
      <AppButton label={t('common.back')} variant="secondary" onPress={() => router.back()} />
    </ScrollView>
  );
}
