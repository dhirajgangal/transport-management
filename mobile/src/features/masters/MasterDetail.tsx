import { useState } from 'react';
import { Pressable, ScrollView, View } from 'react-native';
import { type Href, useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { api } from '@/api/runtime';
import type { ClassifiedError } from '@/api/errors';
import { AppInput } from '@/components/AppInput';
import { AppText } from '@/components/AppText';
import { ConfirmationDialog } from '@/components/ConfirmationDialog';
import { ErrorState } from '@/components/ErrorState';
import { KitIcon, type KitIconName } from '@/components/KitIcon';
import { LoadingState } from '@/components/LoadingState';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { StatusBadge } from '@/components/StatusBadge';
import { documentForm, pickPrivateDocument, sharePrivateAttachment, type PickedDocument } from '@/features/documents/privateFile';
import type { MasterDefinition } from '@/features/masters/catalog';
import { activeSharesValid, asRecord, canManageMasters, masterMutationBlocked, roleMayOpenMaster, stripDriverRestricted } from '@/features/masters/contract';
import { archiveMaster, loadDropdowns, loadMasterRecord, restoreVehicle } from '@/features/masters/masterApi';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useTheme } from '@/theme/ThemeProvider';
import { formatInr } from '@/utils/money';
import { radius, touchTarget } from '@/theme/tokens';

export function MasterDetail({ definition, id, editHref }: { definition: MasterDefinition; id: number; editHref: string }) {
  const { t } = useTranslation();
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const { colors } = useTheme();
  const client = useQueryClient();
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const online = useConnectivityStore((state) => state.online);
  const manage = authenticated && canManageMasters(role, permissions);
  const [confirm, setConfirm] = useState<'archive' | 'restore' | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const record = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'master', definition.kind, id),
    enabled: authenticated && roleMayOpenMaster(role, definition.kind),
    queryFn: ({ signal }) => loadMasterRecord(definition, id, role, signal),
    retry: false,
  });

  const archive = useMutation({
    mutationFn: () => archiveMaster(definition, id),
    onSuccess: async () => {
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'masters', definition.kind) });
      router.back();
    },
  });
  const restore = useMutation({
    mutationFn: () => restoreVehicle(id),
    onSuccess: async () => {
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'master', definition.kind, id) });
      setConfirm(null);
    },
  });

  if (!roleMayOpenMaster(role, definition.kind)) {
    return (
      <View style={{ flex: 1, backgroundColor: colors.background, padding: 18, paddingTop: insets.top + 12 }}>
        <PermissionDeniedState onBack={() => router.back()} />
      </View>
    );
  }
  if (record.isLoading) {
    return <LoadingState />;
  }
  if (record.isError || !record.data) {
    const error = record.error as ClassifiedError | null;
    if (error?.kind === 'forbidden') {
      return <View style={{ flex: 1, padding: 18, paddingTop: insets.top + 12 }}><PermissionDeniedState onBack={() => router.back()} /></View>;
    }
    return <ErrorState onRetry={() => void record.refetch()} />;
  }

  const row = record.data;
  const blocked = (message: string) => {
    if (masterMutationBlocked(online)) {
      setNotice(t('masters.offline'));
      return true;
    }
    setNotice(message);
    return false;
  };

  return (
    <View style={{ flex: 1, backgroundColor: colors.background }}>
      <ScrollView contentContainerStyle={{ paddingBottom: 24, gap: 16 }}>
        <View style={{ backgroundColor: colors.card, paddingTop: insets.top + 8, paddingHorizontal: 18, paddingBottom: 16, flexDirection: 'row', alignItems: 'center', gap: 12 }}>
          <Pressable accessibilityRole="button" accessibilityLabel={t('common.back')} onPress={() => router.back()} style={tile(colors.soft)}>
            <AppText weight="bold" style={{ color: colors.primary, fontSize: 20 }}>{'‹'}</AppText>
          </Pressable>
          <View style={{ flex: 1, minWidth: 0 }}>
            <AppText weight="bold" numberOfLines={1} style={{ fontSize: 22 }}>{definition.title(row) || t(definition.titleKey)}</AppText>
            <AppText muted numberOfLines={1}>{definition.subtitle(row)}</AppText>
          </View>
          <View style={tile(colors.soft)}>
            <KitIcon name={definition.icon} size={22} color={colors.primary} />
          </View>
        </View>
        <View style={{ paddingHorizontal: 18, gap: 16 }}>
          {definition.kind === 'vehicles' ? <VehicleHero row={row} /> : null}
          {definition.kind === 'partners' ? <AppText muted>{t('masters.partnerLogin')}</AppText> : null}
          <FactList definition={definition} row={row} role={role} />
          {definition.kind === 'vehicles' ? <VehicleSections vehicleId={id} manage={manage} role={role} blocked={blocked} /> : null}
          {definition.kind === 'drivers' ? <DriverSections driverId={id} manage={manage} role={role} row={row} blocked={blocked} /> : null}
          {definition.kind === 'fuel-pumps' && role !== 'driver' ? <PumpRates pumpId={id} manage={manage} blocked={blocked} /> : null}
          {notice ? <AppText style={{ color: colors.error }}>{notice}</AppText> : null}
          {manage ? (
            <View style={{ flexDirection: 'row', gap: 8 }}>
              <Pressable accessibilityRole="button" onPress={() => router.push(editHref as Href)} style={{ flex: 1, minHeight: touchTarget, borderRadius: 12, backgroundColor: colors.soft, alignItems: 'center', justifyContent: 'center' }}>
                <AppText weight="semibold" style={{ color: colors.primary }}>{t('masters.edit')}</AppText>
              </Pressable>
              <Pressable accessibilityRole="button" onPress={() => setConfirm('archive')} style={{ flex: 1, minHeight: touchTarget, borderRadius: 12, backgroundColor: colors.soft, alignItems: 'center', justifyContent: 'center' }}>
                <AppText weight="semibold" style={{ color: colors.error }}>{t('masters.archive')}</AppText>
              </Pressable>
              {definition.hasRestore ? (
                <Pressable accessibilityRole="button" onPress={() => setConfirm('restore')} style={{ flex: 1, minHeight: touchTarget, borderRadius: 12, backgroundColor: colors.soft, alignItems: 'center', justifyContent: 'center' }}>
                  <AppText weight="semibold">{t('masters.restore')}</AppText>
                </Pressable>
              ) : null}
            </View>
          ) : null}
        </View>
      </ScrollView>
      <ConfirmationDialog
        visible={confirm !== null}
        title={confirm === 'restore' ? t('masters.restore') : t('masters.archive')}
        body={t('masters.confirmArchive')}
        onCancel={() => setConfirm(null)}
        onConfirm={() => {
          if (blocked('')) {
            setConfirm(null);
            return;
          }
          if (confirm === 'restore') {
            restore.mutate();
          } else {
            archive.mutate();
          }
          setConfirm(null);
        }}
      />
    </View>
  );
}

function VehicleHero({ row }: { row: Record<string, unknown> }) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const reading = typeof row.current_odometer === 'string' ? row.current_odometer : null;
  const grouped = reading ? formatInr(reading).replace('₹', '') : t('dashboard.unavailableValue');
  const status = typeof row.status === 'string' ? row.status : '';
  return (
    <View style={{ gap: 12 }}>
      <View style={{ height: 148, borderRadius: 22, overflow: 'hidden', backgroundColor: colors.primary }}>
        <View style={{ flex: 1, padding: 18, justifyContent: 'space-between' }}>
          <AppText style={{ color: '#F0F6FF' }}>{t('masters.odometer')}</AppText>
          <AppText weight="bold" style={{ color: '#FFFFFF', fontSize: 32 }}>{grouped} {t('masters.km')}</AppText>
          <AppText style={{ color: '#E5EFFC' }}>{reading ? status : t('dashboard.figureUnavailable')}</AppText>
        </View>
      </View>
      <View style={{ flexDirection: 'row', gap: 12 }}>
        <View style={{ flex: 1, backgroundColor: colors.card, borderRadius: radius.card, borderWidth: 1, borderColor: colors.line, padding: 14, gap: 6 }}>
          <AppText muted>{t('masters.mileageUnavailable')}</AppText>
          <AppText weight="bold" style={{ fontSize: 22 }}>{t('dashboard.unavailableValue')}</AppText>
        </View>
        <View style={{ flex: 1, backgroundColor: colors.card, borderRadius: radius.card, borderWidth: 1, borderColor: colors.line, padding: 14, gap: 6 }}>
          <AppText muted>{t('masters.active')}</AppText>
          {status ? <StatusBadge label={status} tone={status === 'active' ? 'success' : 'neutral'} /> : <AppText weight="bold">{t('dashboard.unavailableValue')}</AppText>}
        </View>
      </View>
    </View>
  );
}

function FactList({ definition, row, role }: { definition: MasterDefinition; row: Record<string, unknown>; role: string }) {
  const { t } = useTranslation();
  const visible = definition.fields.filter((field) => !(field.restricted && role === 'driver'));
  return (
    <View style={{ gap: 8 }}>
      {visible.map((field) => {
        const value = row[field.key];
        if (value === null || value === undefined || value === '') {
          return null;
        }
        const shown = moneyKey(field.key) && typeof value === 'string' ? formatInr(value) : String(value);
        return (
          <View key={field.key} style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 12 }}>
            <AppText muted style={{ flex: 1 }}>{t(field.labelKey)}</AppText>
            <AppText style={{ flex: 1, textAlign: 'right' }}>{shown}</AppText>
          </View>
        );
      })}
    </View>
  );
}

function moneyKey(key: string): boolean {
  return key.endsWith('_amount') || key.endsWith('_balance') || key.endsWith('_limit') || key.endsWith('_rate') || key === 'salary_amount' || key === 'current_diesel_rate';
}

function VehicleSections({ vehicleId, manage, role, blocked }: { vehicleId: number; manage: boolean; role: string; blocked: (message: string) => boolean }) {
  const { t } = useTranslation();
  const client = useQueryClient();
  const { userId, companyId, authenticated } = useTenantScope();
  const [driverId, setDriverId] = useState('');
  const [open, setOpen] = useState<'history' | 'documents' | 'partnership' | null>('history');
  const history = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'vehicle-assignments', vehicleId),
    enabled: authenticated,
    queryFn: async ({ signal }) => {
      const response = await api.request<{ assignments: Record<string, unknown>[] }>({ method: 'GET', path: `/vehicles/${vehicleId}/assignments`, signal });
      return response.data.assignments ?? [];
    },
    retry: false,
  });
  const assign = useMutation({
    mutationFn: () => api.request({ method: 'POST', path: `/vehicles/${vehicleId}/assign-driver`, body: { driver_id: Number(driverId) } }),
    onSuccess: async () => {
      setDriverId('');
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'vehicle-assignments', vehicleId) });
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'master', 'vehicles', vehicleId) });
    },
  });
  const unassign = useMutation({
    mutationFn: () => api.request({ method: 'POST', path: `/vehicles/${vehicleId}/unassign-driver` }),
    onSuccess: async () => {
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'vehicle-assignments', vehicleId) });
    },
  });
  const dropdowns = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'masters-dropdowns'),
    enabled: manage,
    queryFn: ({ signal }) => loadDropdowns(signal),
    retry: false,
  });

  return (
    <View style={{ gap: 10 }}>
      <AppText weight="bold" style={{ fontSize: 18 }}>{t('masters.management')}</AppText>
      <SectionRow icon="driver" title={t('masters.driverHistory')} body={t('masters.history')} onPress={() => setOpen(open === 'history' ? null : 'history')} />
      {open === 'history' ? (
        <View style={{ gap: 8 }}>
          {(history.data ?? []).map((item) => (
            <AppText key={String(item.id)}>{nestedName(item, 'driver')} • {String(item.assigned_from ?? '')}</AppText>
          ))}
          {manage ? (
            <View style={{ gap: 8 }}>
              <ChoiceRow label={t('masters.assign')} value={driverId} options={(dropdowns.data?.drivers ?? []).map((item) => ({ value: String(item.id), label: item.label }))} onChange={setDriverId} />
              <Action label={t('masters.assign')} disabled={assign.isPending || driverId === ''} onPress={() => { if (!blocked('')) assign.mutate(); }} />
              <Action label={t('masters.unassign')} disabled={unassign.isPending} onPress={() => { if (!blocked('')) unassign.mutate(); }} />
            </View>
          ) : null}
        </View>
      ) : null}
      <SectionRow icon="document" title={t('masters.documents')} body={t('masters.expirations')} onPress={() => setOpen(open === 'documents' ? null : 'documents')} />
      {open === 'documents' ? <DocumentsPanel path={`/vehicles/${vehicleId}/documents`} manage={manage} kinds={['photo', 'insurance', 'fitness', 'permit', 'puc', 'rc', 'other']} blocked={blocked} /> : null}
      {role !== 'driver' ? (
        <>
          <SectionRow icon="partner" title={t('masters.partnershipRow')} body={t('masters.partnershipHelp')} onPress={() => setOpen(open === 'partnership' ? null : 'partnership')} />
          {open === 'partnership' ? <PartnershipPanel vehicleId={vehicleId} manage={manage} blocked={blocked} /> : null}
          <SectionRow icon="wallet" title={t('masters.fastagUnavailable')} body={t('masters.capitalNote')} />
        </>
      ) : null}
    </View>
  );
}

function DriverSections({ driverId, manage, role, row, blocked }: { driverId: number; manage: boolean; role: string; row: Record<string, unknown>; blocked: (message: string) => boolean }) {
  const { t } = useTranslation();
  const { userId, companyId, authenticated } = useTenantScope();
  const rates = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'driver-rates', driverId),
    enabled: authenticated && (role !== 'driver' || row.user_id !== undefined),
    queryFn: async ({ signal }) => api.request<Record<string, unknown>>({ method: 'GET', path: `/driver-compensation/rates?driver_id=${driverId}`, signal }),
    retry: false,
  });
  const suggestions = asRecord(rates.data?.data.suggested_seed_defaults);
  return (
    <View style={{ gap: 8 }}>
      <AppText weight="bold">{t('masters.rates')}</AppText>
      <AppText muted>{t('masters.compensationNote')}</AppText>
      {typeof suggestions?.salaried_daily_allowance === 'string' ? <AppText>{t('masters.suggestedAllowance')}: {formatInr(suggestions.salaried_daily_allowance)}</AppText> : null}
      {typeof suggestions?.daily_rate_wage === 'string' ? <AppText>{t('masters.suggestedWage')}: {formatInr(suggestions.daily_rate_wage)}</AppText> : null}
      {Array.isArray(rates.data?.data.compensation_rates) ? rates.data.data.compensation_rates.flatMap((item) => {
        const rate = asRecord(item);
        if (!rate) return [];
        return [<AppText key={String(rate.id)}>{String(rate.compensation_type ?? '')} • {String(rate.effective_from ?? '')} • {rate.is_company_default ? t('masters.companyDefault') : formatInr(typeof rate.daily_allowance_amount === 'string' ? rate.daily_allowance_amount : typeof rate.daily_wage_amount === 'string' ? rate.daily_wage_amount : null)}</AppText>];
      }) : null}
      {rates.isError && (rates.error as unknown as ClassifiedError).kind === 'forbidden' ? <AppText muted>{t('denied.body')}</AppText> : null}
      <DocumentsPanel path={`/drivers/${driverId}/documents`} manage={manage && role !== 'driver'} kinds={['photo', 'licence', 'aadhaar', 'other']} blocked={blocked} />
      {manage && row.user_id == null ? <DriverLogin driverId={driverId} blocked={blocked} /> : null}
    </View>
  );
}

function DriverLogin({ driverId, blocked }: { driverId: number; blocked: (message: string) => boolean }) {
  const { t } = useTranslation();
  const client = useQueryClient();
  const { userId, companyId } = useTenantScope();
  const [password, setPassword] = useState('');
  const [email, setEmail] = useState('');
  const login = useMutation({
    mutationFn: () => api.request({ method: 'POST', path: `/drivers/${driverId}/create-login`, body: { password, email: email.trim() === '' ? undefined : email.trim() } }),
    onSuccess: async () => {
      setPassword('');
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'master', 'drivers', driverId) });
    },
  });
  return (
    <View style={{ gap: 8 }}>
      <AppText weight="bold">{t('masters.createLogin')}</AppText>
      <AppInput label={t('masters.password')} value={password} onChangeText={setPassword} secureTextEntry />
      <AppInput label={t('masters.email')} value={email} onChangeText={setEmail} />
      <Action label={t('masters.createLogin')} disabled={login.isPending || password.length < 8} onPress={() => { if (!blocked('')) login.mutate(); }} />
    </View>
  );
}

function PumpRates({ pumpId, manage, blocked }: { pumpId: number; manage: boolean; blocked: (message: string) => boolean }) {
  const { t } = useTranslation();
  const client = useQueryClient();
  const [rate, setRate] = useState('');
  const [effective, setEffective] = useState('');
  const { userId, companyId, authenticated } = useTenantScope();
  const rates = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'pump-rates', pumpId),
    enabled: authenticated,
    queryFn: async ({ signal }) => {
      const response = await api.request<{ rates: Record<string, unknown>[] }>({ method: 'GET', path: `/fuel-pumps/${pumpId}/rates`, signal });
      return response.data.rates ?? [];
    },
    retry: false,
  });
  const add = useMutation({
    mutationFn: () => api.request({ method: 'POST', path: `/fuel-pumps/${pumpId}/rates`, body: { rate_per_litre: rate.trim(), effective_at: effective.trim() } }),
    onSuccess: async () => {
      setRate('');
      setEffective('');
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'pump-rates', pumpId) });
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'master', 'fuel-pumps', pumpId) });
    },
  });
  return (
    <View style={{ gap: 8 }}>
      <AppText weight="bold">{t('masters.rateHistory')}</AppText>
      {(rates.data ?? []).map((item) => (
        <AppText key={String(item.id)}>{formatInr(typeof item.rate_per_litre === 'string' ? item.rate_per_litre : null)} • {String(item.effective_at ?? '')}</AppText>
      ))}
      {manage ? (
        <View style={{ gap: 8 }}>
          <AppInput label={t('masters.rate')} value={rate} onChangeText={setRate} keyboardType="decimal-pad" />
          <AppInput label={t('masters.effective')} value={effective} onChangeText={setEffective} placeholder={t('masters.dateHint')} />
          <Action label={t('masters.addRate')} disabled={add.isPending} onPress={() => { if (!blocked('')) add.mutate(); }} />
          {add.isError ? <AppText>{(add.error as unknown as ClassifiedError).message}</AppText> : null}
        </View>
      ) : null}
    </View>
  );
}

function PartnershipPanel({ vehicleId, manage, blocked }: { vehicleId: number; manage: boolean; blocked: (message: string) => boolean }) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const client = useQueryClient();
  const [shareType, setShareType] = useState('profit');
  const [status, setStatus] = useState('active');
  const [effective, setEffective] = useState('');
  const [partnerId, setPartnerId] = useState('');
  const [percent, setPercent] = useState('');
  const [partnerId2, setPartnerId2] = useState('');
  const [percent2, setPercent2] = useState('');
  const { userId, companyId, authenticated } = useTenantScope();
  const history = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'vehicle-partnerships', vehicleId),
    enabled: authenticated,
    queryFn: async ({ signal }) => {
      const response = await api.request<{ vehicle_partners: Record<string, unknown>[] }>({ method: 'GET', path: `/vehicles/${vehicleId}/partnerships`, signal });
      return (response.data.vehicle_partners ?? []).map((row) => stripDriverRestricted(row, 'owner'));
    },
    retry: false,
  });
  const dropdowns = useQuery({ queryKey: tenantKey({ userId, companyId }, 'masters-dropdowns'), enabled: authenticated && manage, queryFn: ({ signal }) => loadDropdowns(signal), retry: false });
  const second = percent2.trim() !== '';
  const percents = second ? [percent, percent2] : [percent];
  const shares = [
    { partner_id: Number(partnerId), share_percent: percent.trim(), share_type: shareType },
    ...(second ? [{ partner_id: Number(partnerId2), share_percent: percent2.trim(), share_type: shareType }] : []),
  ];
  const save = useMutation({
    mutationFn: () => api.request({
      method: 'POST',
      path: `/vehicles/${vehicleId}/partnerships`,
      body: {
        effective_from: effective.trim(),
        status,
        shares,
      },
    }),
    onSuccess: async () => {
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'vehicle-partnerships', vehicleId) });
    },
  });
  const valid = partnerId !== '' && effective.trim() !== '' && (!second || partnerId2 !== '') && activeSharesValid(percents, status);
  return (
    <View style={{ gap: 8 }}>
      <AppText muted>{t('masters.partnershipHelp')}</AppText>
      <AppText muted>{t('masters.capitalNote')}</AppText>
      {(history.data ?? []).map((item) => (
        <AppText key={String(item.id)}>{nestedName(item, 'partner')} • {String(item.share_type ?? '')} • {typeof item.share_percent === 'string' ? item.share_percent : ''}</AppText>
      ))}
      {manage ? (
        <View style={{ gap: 8 }}>
          <ChoiceRow label={t('masters.partnership')} value={shareType} options={[{ value: 'profit', label: t('masters.profitShare') }, { value: 'ownership', label: t('masters.ownershipShare') }]} onChange={setShareType} />
          <ChoiceRow label={t('masters.active')} value={status} options={[{ value: 'active', label: t('masters.active') }, { value: 'draft', label: t('masters.draft') }, { value: 'ended', label: t('masters.ended') }]} onChange={setStatus} />
          <ChoiceRow label={t('masters.partnersTitle')} value={partnerId} options={(dropdowns.data?.partners ?? []).map((item) => ({ value: String(item.id), label: item.label }))} onChange={setPartnerId} />
          <AppInput label={t('masters.share')} value={percent} onChangeText={setPercent} keyboardType="decimal-pad" />
          <ChoiceRow label={t('masters.partnersTitle')} value={partnerId2} options={(dropdowns.data?.partners ?? []).map((item) => ({ value: String(item.id), label: item.label }))} onChange={setPartnerId2} />
          <AppInput label={t('masters.share')} value={percent2} onChangeText={setPercent2} keyboardType="decimal-pad" />
          <AppInput label={t('masters.effective')} value={effective} onChangeText={setEffective} placeholder={t('masters.dateHint')} />
          {!valid && percent.trim() !== '' ? <AppText style={{ color: colors.error }}>{t('masters.partnershipHelp')}</AppText> : null}
          <Action label={t('masters.save')} disabled={save.isPending || !valid} onPress={() => { if (!blocked('')) save.mutate(); }} />
          {save.isError ? <AppText>{(save.error as unknown as ClassifiedError).message}</AppText> : null}
        </View>
      ) : null}
    </View>
  );
}

function DocumentsPanel({ path, manage, kinds, blocked }: { path: string; manage: boolean; kinds: string[]; blocked: (message: string) => boolean }) {
  const { t } = useTranslation();
  const client = useQueryClient();
  const [kind, setKind] = useState(kinds[0] ?? 'other');
  const [expires, setExpires] = useState('');
  const [file, setFile] = useState<PickedDocument | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const { userId, companyId, authenticated } = useTenantScope();
  const documents = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'documents', path),
    enabled: authenticated,
    queryFn: async ({ signal }) => {
      const response = await api.request<{ documents: Record<string, unknown>[] }>({ method: 'GET', path, signal });
      return response.data.documents ?? [];
    },
    retry: false,
  });
  const upload = useMutation({
    mutationFn: () => {
      if (!file) {
        throw new Error('file');
      }
      return api.request({ method: 'POST', path, formData: documentForm(file, { document_type: kind, expires_on: expires }) });
    },
    onSuccess: async () => {
      setFile(null);
      setExpires('');
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'documents', path) });
    },
  });
  return (
    <View style={{ gap: 8 }}>
      {(documents.data ?? []).map((item) => (
        <View key={String(item.id)} style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 8, alignItems: 'center' }}>
          <AppText style={{ flex: 1 }}>{String(item.document_type ?? '')} • {String(item.expires_on ?? t('masters.notLoaded'))}</AppText>
          {typeof item.attachment_id === 'number' ? (
            <Action label={t('masters.download')} onPress={() => { void sharePrivateAttachment(item.attachment_id as number).catch(() => setNotice(t('error.body'))); }} />
          ) : null}
        </View>
      ))}
      {manage ? (
        <View style={{ gap: 8 }}>
          <AppText muted>{t('masters.fileTypes')}</AppText>
          <ChoiceRow label={t('masters.documentType')} value={kind} options={kinds.map((item) => ({ value: item, label: item }))} onChange={setKind} />
          <AppInput label={t('masters.expires')} value={expires} onChangeText={setExpires} placeholder={t('masters.dateHint')} />
          <Action label={file ? file.name : t('masters.chooseFile')} onPress={() => { void pickPrivateDocument().then((picked) => setFile(picked)); }} />
          <Action label={t('masters.upload')} disabled={upload.isPending} onPress={() => {
            if (!file) {
              setNotice(t('masters.noFile'));
              return;
            }
            if (!blocked('')) upload.mutate();
          }} />
        </View>
      ) : null}
      {notice ? <AppText>{notice}</AppText> : null}
    </View>
  );
}

function SectionRow({ icon, title, body, onPress }: { icon: KitIconName; title: string; body: string; onPress?: () => void }) {
  const { colors } = useTheme();
  return (
    <Pressable accessibilityRole="button" onPress={onPress} style={{ backgroundColor: colors.card, borderRadius: radius.card, borderWidth: 1, borderColor: colors.line, padding: 14, flexDirection: 'row', gap: 12, alignItems: 'center' }}>
      <View style={tile(colors.soft)}><KitIcon name={icon} size={20} color={colors.primary} /></View>
      <View style={{ flex: 1, minWidth: 0 }}>
        <AppText weight="semibold">{title}</AppText>
        <AppText muted numberOfLines={2}>{body}</AppText>
      </View>
    </Pressable>
  );
}

function ChoiceRow({ label, value, options, onChange }: { label: string; value: string; options: { value: string; label: string }[]; onChange: (value: string) => void }) {
  const { colors } = useTheme();
  return (
    <View style={{ gap: 8 }}>
      <AppText weight="semibold">{label}</AppText>
      <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
        {options.map((option) => {
          const selected = option.value === value;
          return (
            <Pressable key={option.value} accessibilityRole="button" onPress={() => onChange(option.value)} style={{ minHeight: touchTarget, paddingHorizontal: 12, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: selected ? colors.primary : colors.soft }}>
              <AppText weight="semibold" style={{ color: selected ? '#FFFFFF' : colors.text }}>{option.label}</AppText>
            </Pressable>
          );
        })}
      </View>
    </View>
  );
}

function Action({ label, onPress, disabled }: { label: string; onPress: () => void; disabled?: boolean }) {
  const { colors } = useTheme();
  return (
    <Pressable accessibilityRole="button" disabled={disabled} onPress={onPress} style={{ minHeight: touchTarget, borderRadius: 12, backgroundColor: colors.primary, opacity: disabled ? 0.5 : 1, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 12 }}>
      <AppText weight="semibold" style={{ color: '#FFFFFF' }}>{label}</AppText>
    </Pressable>
  );
}

function nestedName(row: Record<string, unknown>, key: string): string {
  const value = asRecord(row[key]);
  const name = value?.name ?? value?.registration_number;
  return typeof name === 'string' ? name : '';
}

function tile(backgroundColor: string) {
  return { width: 48, height: 48, borderRadius: 16, backgroundColor, alignItems: 'center' as const, justifyContent: 'center' as const };
}
