import { useState } from 'react';
import { ScrollView, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { shouldEndSession } from '@/api/errors';
import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppInput } from '@/components/AppInput';
import { AppText } from '@/components/AppText';
import { LoadingState } from '@/components/LoadingState';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SubscriptionBlockedState } from '@/components/SubscriptionBlockedState';
import { loadDropdowns } from '@/features/masters/masterApi';
import { ChoiceChips } from '@/features/operations/ChoiceChips';
import {
  canManageTrips,
  clientUuidOrOmit,
  correctionReasonRequired,
  mutationRefusedOffline,
  newIdempotencyKey,
  textOf,
  tripCreateAssignment,
  tripEditable,
} from '@/features/operations/contract';
import { loadTrip, readClassified } from '@/features/operations/operationsApi';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useTheme } from '@/theme/ThemeProvider';

export function TripForm({ id }: { id: number | null }) {
  const mode = id === null ? 'create' : 'edit';
  const { t } = useTranslation();
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const { colors } = useTheme();
  const client = useQueryClient();
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const online = useConnectivityStore((state) => state.online);
  const manage = authenticated && canManageTrips(permissions);
  const existing = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'trip', id, role),
    enabled: authenticated && mode === 'edit' && id !== null,
    queryFn: ({ signal }) => loadTrip(id as number, role, signal),
    retry: false,
  });
  const options = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'masters-dropdowns'),
    enabled: manage,
    queryFn: ({ signal }) => loadDropdowns(signal),
    retry: false,
  });
  const status = existing.data ? textOf(existing.data, 'status') : 'draft';
  const [vehicleId, setVehicleId] = useState('');
  const [driverId, setDriverId] = useState('');
  const [partyId, setPartyId] = useState('');
  const [originId, setOriginId] = useState('');
  const [destinationId, setDestinationId] = useState('');
  const [startDate, setStartDate] = useState('');
  const [endDate, setEndDate] = useState('');
  const [freight, setFreight] = useState('');
  const [loading, setLoading] = useState('');
  const [unloading, setUnloading] = useState('');
  const [notes, setNotes] = useState('');
  const [reason, setReason] = useState('');
  const [localError, setLocalError] = useState('');
  const [idempotencyKey, setIdempotencyKey] = useState(newIdempotencyKey);
  const seeded = existing.data;
  const [seededId, setSeededId] = useState<number | null>(null);
  if (seeded && seededId !== id) {
    setSeededId(id);
    setPartyId(textOf(seeded, 'party_id'));
    setOriginId(textOf(seeded, 'origin_location_id'));
    setDestinationId(textOf(seeded, 'destination_location_id'));
    setStartDate(textOf(seeded, 'planned_start_date'));
    setEndDate(textOf(seeded, 'planned_end_date'));
    setFreight(textOf(seeded, 'freight_amount'));
    setLoading(textOf(seeded, 'loading_details'));
    setUnloading(textOf(seeded, 'unloading_details'));
    setNotes(textOf(seeded, 'notes'));
  }

  const save = useMutation({
    mutationFn: async () => {
      const body: Record<string, string> = {};
      const assign = tripCreateAssignment(vehicleId, driverId);
      if (mode === 'create' && assign === 'both') {
        throw new Error('both');
      }
      if (mode === 'create') {
        const uuid = clientUuidOrOmit(idempotencyKey);
        if (uuid) {
          body.client_uuid = uuid;
        }
        if (vehicleId && driverId) {
          body.vehicle_id = vehicleId;
          body.driver_id = driverId;
        }
      }
      if (partyId) body.party_id = partyId;
      if (originId) body.origin_location_id = originId;
      if (destinationId) body.destination_location_id = destinationId;
      if (startDate) body.planned_start_date = startDate;
      if (endDate) body.planned_end_date = endDate;
      if (role !== 'driver' && freight.trim() !== '') body.freight_amount = freight.trim();
      if (loading) body.loading_details = loading;
      if (unloading) body.unloading_details = unloading;
      if (notes) body.notes = notes;
      if (mode === 'edit' && correctionReasonRequired(status)) {
        body.correction_reason = reason.trim();
      }
      if (mode === 'create') {
        return api.request({ method: 'POST', path: '/trips', body, idempotencyKey });
      }
      return api.request({ method: 'PATCH', path: `/trips/${id}`, body });
    },
    onSuccess: async () => {
      setIdempotencyKey(newIdempotencyKey());
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'trips') });
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'trip', id) });
      router.back();
    },
  });

  if (!manage) {
    return (
      <View style={{ flex: 1, backgroundColor: colors.background, padding: 18, paddingTop: insets.top + 12 }}>
        <PermissionDeniedState onBack={() => router.back()} />
      </View>
    );
  }
  if (mode === 'edit' && existing.data && !tripEditable(status)) {
    return (
      <View style={{ flex: 1, backgroundColor: colors.background, padding: 18, paddingTop: insets.top + 12, gap: 12 }}>
        <AppText weight="bold" style={{ fontSize: 22 }}>{t('ops.verifiedLocked')}</AppText>
        <AppButton label={t('common.back')} variant="secondary" onPress={() => router.back()} />
      </View>
    );
  }

  const classified = readClassified(save.error);
  const subscription = classified?.kind === 'subscription';
  const fieldError = (key: string) => classified?.fieldErrors?.[key]?.[0];

  return (
    <ScrollView
      keyboardShouldPersistTaps="handled"
      style={{ flex: 1, backgroundColor: colors.background }}
      contentContainerStyle={{ padding: 18, paddingTop: insets.top + 12, paddingBottom: 28 + insets.bottom, gap: 14 }}
    >
      <AppText weight="bold" style={{ fontSize: 28 }}>{mode === 'create' ? t('ops.addTrip') : t('masters.edit')}</AppText>
      {mode === 'edit' && existing.isLoading ? <LoadingState /> : null}
      {subscription ? <SubscriptionBlockedState /> : null}
      {localError || (save.error instanceof Error && save.error.message === 'both') ? <AppText style={{ color: colors.error }}>{t('ops.assignBoth')}</AppText> : null}
      {classified && !shouldEndSession(classified) && classified.message ? <AppText style={{ color: colors.error }}>{classified.message}</AppText> : null}
      {mode === 'create' ? (
        <>
          <AppText weight="semibold">{t('ops.vehicle')}</AppText>
          <ChoiceChips value={vehicleId} onChange={setVehicleId} options={(options.data?.vehicles ?? []).map((item) => ({ id: String(item.id), label: item.label }))} />
          <AppText weight="semibold">{t('ops.driver')}</AppText>
          <ChoiceChips value={driverId} onChange={setDriverId} options={(options.data?.drivers ?? []).map((item) => ({ id: String(item.id), label: item.label }))} />
        </>
      ) : null}
      <AppText weight="semibold">{t('ops.party')}</AppText>
      <ChoiceChips value={partyId} onChange={setPartyId} options={(options.data?.parties ?? []).map((item) => ({ id: String(item.id), label: item.label }))} />
      <AppText weight="semibold">{t('ops.origin')}</AppText>
      <ChoiceChips value={originId} onChange={setOriginId} options={(options.data?.locations ?? []).map((item) => ({ id: String(item.id), label: item.label }))} />
      <AppText weight="semibold">{t('ops.destination')}</AppText>
      <ChoiceChips value={destinationId} onChange={setDestinationId} options={(options.data?.locations ?? []).map((item) => ({ id: String(item.id), label: item.label }))} />
      <AppInput label={t('ops.startDate')} value={startDate} onChangeText={setStartDate} placeholder={t('ops.dateHint')} autoCapitalize="none" error={fieldError('planned_start_date')} />
      <AppInput label={t('ops.endDate')} value={endDate} onChangeText={setEndDate} placeholder={t('ops.dateHint')} autoCapitalize="none" />
      {role !== 'driver' ? (
        <AppInput label={t('ops.freight')} value={freight} onChangeText={setFreight} keyboardType="decimal-pad" autoCapitalize="none" error={fieldError('freight_amount')} />
      ) : null}
      <AppInput label={t('ops.loading')} value={loading} onChangeText={setLoading} />
      <AppInput label={t('ops.unloading')} value={unloading} onChangeText={setUnloading} />
      <AppInput label={t('ops.notes')} value={notes} onChangeText={setNotes} />
      {mode === 'edit' && correctionReasonRequired(status) ? (
        <AppInput label={t('ops.correction')} value={reason} onChangeText={setReason} error={fieldError('correction_reason')} />
      ) : null}
      <AppButton
        label={t('ops.save')}
        disabled={save.isPending}
        onPress={() => {
          setLocalError('');
          if (mutationRefusedOffline(online)) {
            setLocalError(t('ops.offline'));
            return;
          }
          if (mode === 'create' && tripCreateAssignment(vehicleId, driverId) === 'both') {
            setLocalError(t('ops.assignBoth'));
            return;
          }
          save.mutate();
        }}
      />
      {localError ? <AppText style={{ color: colors.error }}>{localError}</AppText> : null}
    </ScrollView>
  );
}
