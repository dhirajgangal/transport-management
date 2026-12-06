import { RequiredCheck } from '@/components/FieldParts';
import { useEffect, useState } from 'react';
import { View } from 'react-native';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { AnimatedPressable } from '@/components/AnimatedPressable';
import { api } from '@/api/runtime';
import type { ClassifiedError } from '@/api/errors';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppInput } from '@/components/AppInput';
import { AppText } from '@/components/AppText';
import { BottomSheet } from '@/components/BottomSheet';
import { DateField } from '@/components/DateField';
import { ErrorState } from '@/components/ErrorState';
import { FilterBar } from '@/components/FilterBar';
import { InfoNote } from '@/components/InfoNote';
import { ListGroup, ListItem } from '@/components/ListItem';
import { PasswordInput } from '@/components/PasswordInput';
import { SelectInput } from '@/components/SelectInput';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { showSuccess } from '@/components/Toast';
import { useUploadOnce } from '@/features/documents/useUploadOnce';
import { AttachmentField } from '@/features/documents/AttachmentField';
import { sharePrivateAttachment, type PickedDocument } from '@/features/documents/privateFile';
import { activeSharesValid, sharePercentTotal, asRecord, masterMutationBlocked, stripDriverRestricted } from '@/features/masters/contract';
import { loadDropdowns, type NamedOption } from '@/features/masters/masterApi';
import { readableDate } from '@/features/masters/presentation';
import { valueLabel } from '@/features/shared/labels';
import { useSendOnce } from '@/features/shared/useSendOnce';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useTheme } from '@/theme/ThemeProvider';
import { layout, space, touchTarget } from '@/theme/tokens';
import { formatInr } from '@/utils/money';

/*
 * The record sections of a vehicle, driver or pump, each in its own sheet. A panel stays mounted
 * while its sheet is closed, so typed input survives closing it; `onDraft` tells the screen to ask
 * before leaving. Nothing is sent except by the named button in the sheet.
 */

type SheetProps = { visible: boolean; onClose: () => void };
type DraftProps<K extends string> = SheetProps & { onDraft: (key: K, dirty: boolean) => void };

function useDraftReport<K extends string>(key: K, dirty: boolean, onDraft: (key: K, dirty: boolean) => void): void {
  useEffect(() => {
    onDraft(key, dirty);
  }, [dirty, key, onDraft]);
}

/** One offline check and one double-tap lock for every send in a sheet. */
function useSheetSend() {
  const { t } = useTranslation();
  const online = useConnectivityStore((state) => state.online);
  const [notice, setNotice] = useState('');
  const sendOnce = useSendOnce();
  const send = (start: (done: () => void) => void) => {
    if (masterMutationBlocked(online)) {
      setNotice(t('masters.offline'));
      return;
    }
    setNotice('');
    sendOnce(start);
  };
  return { notice, setNotice, send };
}

function Problem({ text }: { text: string | undefined }) {
  const { colors } = useTheme();
  return text ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{text}</AppText> : null;
}

/** A text action at the end of a row. A full button would collapse there. */
function RowAction({ label, onPress }: { label: string; onPress: () => void }) {
  const { colors } = useTheme();
  return (
    <AnimatedPressable accessibilityRole="button" onPress={onPress} style={{ minHeight: touchTarget, minWidth: touchTarget, justifyContent: 'center', alignItems: 'flex-end' }}>
      <AppText variant="label" numberOfLines={1} style={{ color: colors.primaryText }}>{label}</AppText>
    </AnimatedPressable>
  );
}

function message(error: unknown): string | undefined {
  return error ? (error as ClassifiedError).message : undefined;
}

function toOptions(rows: NamedOption[] | undefined) {
  return (rows ?? []).map((item) => ({ id: String(item.id), label: item.label }));
}

function nestedName(row: Record<string, unknown>, key: string): string {
  const value = asRecord(row[key]);
  const name = value?.name ?? value?.registration_number;
  return typeof name === 'string' ? name : '';
}

function useDropdowns(enabled: boolean) {
  const { userId, companyId, authenticated } = useTenantScope();
  return useQuery({
    queryKey: tenantKey({ userId, companyId }, 'masters-dropdowns'),
    enabled: authenticated && enabled,
    queryFn: ({ signal }) => loadDropdowns(signal),
    retry: false,
  });
}

export function AssignmentPanel({ vehicleId, manage, visible, onClose, onDraft }: DraftProps<'assignment'> & { vehicleId: number; manage: boolean }) {
  const { t } = useTranslation();
  const locale = usePreferenceStore((state) => state.locale);
  const client = useQueryClient();
  const { userId, companyId, authenticated } = useTenantScope();
  const [driverId, setDriverId] = useState('');
  const [ending, setEnding] = useState(false);
  const { notice, send } = useSheetSend();
  useDraftReport('assignment', driverId !== '', onDraft);
  const history = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'vehicle-assignments', vehicleId),
    enabled: authenticated && visible,
    queryFn: async ({ signal }) => {
      const response = await api.request<{ assignments: Record<string, unknown>[] }>({ method: 'GET', path: `/vehicles/${vehicleId}/assignments`, signal });
      return response.data.assignments ?? [];
    },
    retry: false,
  });
  const dropdowns = useDropdowns(manage && visible);
  const refresh = async () => {
    await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'vehicle-assignments', vehicleId) });
    await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'master', 'vehicles', vehicleId) });
  };
  const assign = useMutation({
    mutationFn: () => api.request({ method: 'POST', path: `/vehicles/${vehicleId}/assign-driver`, body: { driver_id: Number(driverId) } }),
    onSuccess: async () => {
      setDriverId('');
      showSuccess(t('common.saved'));
      onClose();
      await refresh();
    },
  });
  const unassign = useMutation({
    mutationFn: () => api.request({ method: 'POST', path: `/vehicles/${vehicleId}/unassign-driver` }),
    onSuccess: async () => {
      setEnding(false);
      showSuccess(t('common.saved'));
      onClose();
      await refresh();
    },
  });
  const close = () => {
    setEnding(false);
    onClose();
  };
  const rows = history.data ?? [];
  const footer = !manage ? undefined : ending ? (
    <>
      <Problem text={notice || message(unassign.error)} />
      <AppText>{t('masters.confirmUnassign')}</AppText>
      <AppButton label={t('masters.unassign')} variant="danger" loading={unassign.isPending} onPress={() => send((done) => unassign.mutate(undefined, { onSettled: done }))} />
      <AppButton label={t('common.cancel')} variant="secondary" onPress={() => setEnding(false)} />
    </>
  ) : (
    <>
      <Problem text={notice || message(assign.error)} />
      <AppButton label={t('masters.assign')} loading={assign.isPending} disabled={driverId === ''} onPress={() => send((done) => assign.mutate(undefined, { onSettled: done }))} />
      {rows.some((item) => !item.assigned_to) ? <AppButton label={t('masters.unassign')} variant="dangerSoft" onPress={() => setEnding(true)} /> : null}
    </>
  );
  return (
    <RequiredCheck notice={notice}>
    <BottomSheet visible={visible} title={t('masters.driverHistory')} onClose={close} footer={footer}>
      {manage && !ending ? <SelectInput searchable label={t('masters.assign')} value={driverId} onChange={setDriverId} options={toOptions(dropdowns.data?.drivers)} /> : null}
      {history.isLoading ? <SkeletonLoader rows={2} /> : null}
      {history.isError ? <ErrorState onRetry={() => { void history.refetch(); }} /> : null}
      {history.isSuccess && rows.length === 0 ? <AppText muted>{t('masters.noHistory')}</AppText> : null}
      {rows.length > 0 ? (
        <ListGroup>
          {rows.map((item) => (
            <ListItem
              key={String(item.id)}
              icon="driver"
              title={nestedName(item, 'driver') || t('masters.notLoaded')}
              subtitle={[item.assigned_from, item.assigned_to].filter((value): value is string => typeof value === 'string' && value !== '').map((value) => readableDate(value, locale)).join(' → ') || undefined}
            />
          ))}
        </ListGroup>
      ) : null}
    </BottomSheet>
    </RequiredCheck>
  );
}

export function DocumentsPanel({ path, manage, kinds, visible, onClose, onDraft }: DraftProps<'documents'> & { path: string; manage: boolean; kinds: string[] }) {
  const { t } = useTranslation();
  const locale = usePreferenceStore((state) => state.locale);
  const client = useQueryClient();
  const first = kinds[0] ?? 'other';
  const [kind, setKind] = useState(first);
  const [expires, setExpires] = useState('');
  const [issued, setIssued] = useState('');
  const [number, setNumber] = useState('');
  const [uploadOnce, forgetUpload] = useUploadOnce();
  const [file, setFile] = useState<PickedDocument | null>(null);
  // Saving waits until the chosen photo or file has been read.
  const [reading, setReading] = useState(false);
  const { notice, setNotice, send } = useSheetSend();
  const { userId, companyId, authenticated } = useTenantScope();
  useDraftReport('documents', [expires, issued, number].some((value) => value !== '') || file !== null, onDraft);
  const documents = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'documents', path),
    enabled: authenticated && visible,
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
      return uploadOnce(path, file, { document_type: kind, expires_on: expires, issued_on: issued, document_number: number });
    },
    onSuccess: async () => {
      forgetUpload();
      setFile(null);
      setExpires('');
      setIssued('');
      setNumber('');
      showSuccess(t('common.saved'));
      onClose();
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'documents', path) });
    },
  });
  const rows = documents.data ?? [];
  return (
    <RequiredCheck notice={notice}>
    <BottomSheet
      visible={visible}
      title={t('masters.documents')}
      onClose={onClose}
      footer={manage ? (
        <>
          <Problem text={notice || message(upload.error)} />
          <AppButton label={t('masters.upload')} loading={upload.isPending || reading} onPress={() => {
            if (!file) {
              setNotice(t('masters.noFile'));
              return;
            }
            send((done) => upload.mutate(undefined, { onSettled: done }));
          }} />
        </>
      ) : notice ? <Problem text={notice} /> : undefined}
    >
      {documents.isLoading ? <SkeletonLoader rows={2} /> : null}
      {documents.isError ? <ErrorState onRetry={() => { void documents.refetch(); }} /> : null}
      {documents.isSuccess && rows.length === 0 ? <AppText muted>{t('masters.noDocuments')}</AppText> : null}
      {rows.length > 0 ? (
        <ListGroup>
          {rows.map((item) => (
            <ListItem
              key={String(item.id)}
              icon="document"
              title={valueLabel(t, String(item.document_type ?? ''))}
              subtitle={typeof item.expires_on === 'string' ? `${t('masters.expires')}: ${readableDate(item.expires_on, locale)}` : undefined}
              right={typeof item.attachment_id === 'number' ? (
                <RowAction label={t('masters.download')} onPress={() => { void sharePrivateAttachment(item.attachment_id as number).catch(() => setNotice(t('error.body'))); }} />
              ) : undefined}
            />
          ))}
        </ListGroup>
      ) : null}
      {manage ? (
        <>
          <InfoNote text={t('masters.fileTypes')} />
          <SelectInput required label={t('masters.documentType')} value={kind} onChange={setKind} clearable={false} options={kinds.map((item) => ({ id: item, label: valueLabel(t, item) }))} />
          <AppInput label={t('masters.documentNumber')} value={number} onChangeText={setNumber} autoCapitalize="characters" />
          <DateField label={t('masters.issued')} value={issued} onChange={setIssued} clearable />
          <DateField label={t('masters.expires')} value={expires} onChange={setExpires} clearable />
          <AttachmentField file={file} onChange={(next) => { setFile(next); setNotice(''); }} onBusyChange={setReading} cameraLabel={t('stops.takePhoto')} pickLabel={t('masters.chooseFile')} />
        </>
      ) : null}
    </BottomSheet>
    </RequiredCheck>
  );
}

export function CompensationRatesPanel({ driverId, enabled, visible, onClose }: SheetProps & { driverId: number; enabled: boolean }) {
  const { t } = useTranslation();
  const locale = usePreferenceStore((state) => state.locale);
  const { userId, companyId, authenticated, role, permissions } = useTenantScope();
  const canAdd = role !== 'driver' && permissions.includes('trips.manage');
  const rates = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'driver-rates', driverId),
    enabled: authenticated && enabled && visible,
    queryFn: async ({ signal }) => api.request<Record<string, unknown>>({ method: 'GET', path: `/driver-compensation/rates?driver_id=${driverId}`, signal }),
    retry: false,
  });
  const suggestions = asRecord(rates.data?.data.suggested_seed_defaults);
  const rows = Array.isArray(rates.data?.data.compensation_rates)
    ? rates.data.data.compensation_rates.flatMap((item) => {
        const rate = asRecord(item);
        return rate ? [rate] : [];
      })
    : [];
  const forbidden = rates.isError && (rates.error as unknown as ClassifiedError).kind === 'forbidden';
  return (
    <BottomSheet visible={visible} title={t('masters.rates')} onClose={onClose}>
      <InfoNote text={t('masters.compensationNote')} />
      {rates.isLoading ? <SkeletonLoader rows={2} /> : null}
      {forbidden ? <AppText muted>{t('denied.body')}</AppText> : null}
      {rates.isError && !forbidden ? <ErrorState onRetry={() => { void rates.refetch(); }} /> : null}
      {typeof suggestions?.salaried_daily_allowance === 'string' ? <AppText>{t('masters.suggestedAllowance')}: {formatInr(suggestions.salaried_daily_allowance)}</AppText> : null}
      {typeof suggestions?.daily_rate_wage === 'string' ? <AppText>{t('masters.suggestedWage')}: {formatInr(suggestions.daily_rate_wage)}</AppText> : null}
      {rows.length > 0 ? (
        <ListGroup>
          {rows.map((rate) => (
            <ListItem
              key={String(rate.id)}
              icon="wallet"
              title={valueLabel(t, String(rate.compensation_type ?? ''))}
              subtitle={typeof rate.effective_from === 'string' ? readableDate(rate.effective_from, locale) : undefined}
              right={<AppText weight="semibold" tabular>{rate.is_company_default ? t('masters.companyDefault') : formatInr(typeof rate.daily_allowance_amount === 'string' ? rate.daily_allowance_amount : typeof rate.daily_wage_amount === 'string' ? rate.daily_wage_amount : null)}</AppText>}
            />
          ))}
        </ListGroup>
      ) : null}
      {rates.isSuccess && canAdd ? <AddRate driverId={driverId} onAdded={() => { void rates.refetch(); }} /> : null}
    </BottomSheet>
  );
}

/** A rate for this driver from a chosen date. The server stores exactly what is typed; nothing is prefilled. */
function AddRate({ driverId, onAdded }: { driverId: number; onAdded: () => void }) {
  const { t } = useTranslation();
  const [kind, setKind] = useState('salaried_driver');
  const [amount, setAmount] = useState('');
  const [from, setFrom] = useState('');
  const { notice, send } = useSheetSend();
  const add = useMutation({
    mutationFn: () => api.request({
      method: 'POST',
      path: '/driver-compensation/rates',
      body: { driver_id: driverId, compensation_type: kind, effective_from: from, [kind === 'salaried_driver' ? 'daily_allowance_amount' : 'daily_wage_amount']: amount.trim() },
    }),
    onSuccess: () => {
      setAmount('');
      setFrom('');
      showSuccess(t('common.saved'));
      onAdded();
    },
  });
  return (
    <AppCard style={{ gap: space.md }}>
      <AppText variant="label">{t('rateForm.title')}</AppText>
      <FilterBar value={kind} onChange={setKind} options={[{ id: 'salaried_driver', label: t('rateForm.salaried') }, { id: 'daily_rate_driver', label: t('rateForm.daily') }]} />
      <AppInput required label={t(kind === 'salaried_driver' ? 'rateForm.allowance' : 'rateForm.wage')} value={amount} onChangeText={setAmount} keyboardType="decimal-pad" />
      <DateField required label={t('rateForm.from')} value={from} onChange={setFrom} />
      <Problem text={notice || message(add.error)} />
      <AppButton label={t('rateForm.add')} loading={add.isPending} disabled={!/^\d{1,9}(\.\d{1,2})?$/.test(amount.trim()) || !from} onPress={() => send((done) => add.mutate(undefined, { onSettled: done }))} />
    </AppCard>
  );
}

export function DriverLoginPanel({ driverId, visible, onClose, onDraft }: DraftProps<'login'> & { driverId: number }) {
  const { t } = useTranslation();
  const client = useQueryClient();
  const { userId, companyId } = useTenantScope();
  const [password, setPassword] = useState('');
  const [email, setEmail] = useState('');
  const { notice, send } = useSheetSend();
  useDraftReport('login', password !== '' || email !== '', onDraft);
  const login = useMutation({
    mutationFn: () => api.request({ method: 'POST', path: `/drivers/${driverId}/create-login`, body: { password, email: email.trim() === '' ? undefined : email.trim() } }),
    onSuccess: async () => {
      setPassword('');
      setEmail('');
      showSuccess(t('common.saved'));
      onClose();
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'master', 'drivers', driverId) });
    },
  });
  return (
    <RequiredCheck notice={notice}>
    <BottomSheet
      visible={visible}
      title={t('masters.createLogin')}
      onClose={onClose}
      footer={
        <>
          <Problem text={notice || message(login.error)} />
          <AppButton label={t('masters.createLogin')} loading={login.isPending} disabled={password.length < 8} onPress={() => send((done) => login.mutate(undefined, { onSettled: done }))} />
        </>
      }
    >
      <PasswordInput required label={t('masters.password')} value={password} onChangeText={setPassword} />
      <AppInput label={t('masters.email')} value={email} onChangeText={setEmail} keyboardType="email-address" autoCapitalize="none" autoCorrect={false} />
    </BottomSheet>
    </RequiredCheck>
  );
}

export function PumpRatesPanel({ pumpId, manage, visible, onClose, onDraft }: DraftProps<'pump-rates'> & { pumpId: number; manage: boolean }) {
  const { t } = useTranslation();
  const locale = usePreferenceStore((state) => state.locale);
  const client = useQueryClient();
  const [rate, setRate] = useState('');
  const [effective, setEffective] = useState('');
  const { userId, companyId, authenticated } = useTenantScope();
  const { notice, send } = useSheetSend();
  useDraftReport('pump-rates', rate !== '' || effective !== '', onDraft);
  const rates = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'pump-rates', pumpId),
    enabled: authenticated && visible,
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
      showSuccess(t('common.saved'));
      onClose();
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'pump-rates', pumpId) });
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'master', 'fuel-pumps', pumpId) });
    },
  });
  const rows = rates.data ?? [];
  return (
    <RequiredCheck notice={notice}>
    <BottomSheet
      visible={visible}
      title={t('masters.rateHistory')}
      onClose={onClose}
      footer={manage ? (
        <>
          <Problem text={notice || message(add.error)} />
          <AppButton label={t('masters.addRate')} loading={add.isPending} onPress={() => send((done) => add.mutate(undefined, { onSettled: done }))} />
        </>
      ) : undefined}
    >
      {manage ? (
        <>
          <AppInput required label={t('masters.rate')} value={rate} onChangeText={setRate} keyboardType="decimal-pad" />
          {/* Typed, because the server also accepts a time of day here. */}
          <AppInput required label={t('masters.effective')} value={effective} onChangeText={setEffective} placeholder={t('masters.dateHint')} autoCapitalize="none" />
        </>
      ) : null}
      {rates.isLoading ? <SkeletonLoader rows={2} /> : null}
      {rates.isError ? <ErrorState onRetry={() => { void rates.refetch(); }} /> : null}
      {rows.length > 0 ? (
        <ListGroup>
          {rows.map((item) => (
            <ListItem
              key={String(item.id)}
              icon="fuel-pump"
              title={formatInr(typeof item.rate_per_litre === 'string' ? item.rate_per_litre : null)}
              subtitle={typeof item.effective_at === 'string' ? readableDate(item.effective_at, locale) : undefined}
            />
          ))}
        </ListGroup>
      ) : null}
    </BottomSheet>
    </RequiredCheck>
  );
}

type Holder = { partnerId: string; percent: string };
const emptyHolders: Holder[] = [{ partnerId: '', percent: '' }];

export function PartnershipPanel({ vehicleId, manage, visible, onClose, onDraft }: DraftProps<'partnership'> & { vehicleId: number; manage: boolean }) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const client = useQueryClient();
  const [shareType, setShareType] = useState('profit');
  const [status, setStatus] = useState('active');
  const [effective, setEffective] = useState('');
  const [holders, setHolders] = useState<Holder[]>(emptyHolders);
  const setHolder = (index: number, next: Partial<Holder>) => setHolders((current) => current.map((item, at) => (at === index ? { ...item, ...next } : item)));
  const { userId, companyId, authenticated } = useTenantScope();
  const { notice, send } = useSheetSend();
  useDraftReport('partnership', effective !== '' || holders.some((item) => item.partnerId !== '' || item.percent !== ''), onDraft);
  const history = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'vehicle-partnerships', vehicleId),
    enabled: authenticated && visible,
    queryFn: async ({ signal }) => {
      const response = await api.request<{ vehicle_partners: Record<string, unknown>[] }>({ method: 'GET', path: `/vehicles/${vehicleId}/partnerships`, signal });
      return (response.data.vehicle_partners ?? []).map((row) => stripDriverRestricted(row, 'owner'));
    },
    retry: false,
  });
  const dropdowns = useDropdowns(manage && visible);
  const shares = holders.map((item) => ({ partner_id: Number(item.partnerId), share_percent: item.percent.trim(), share_type: shareType }));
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
      setEffective('');
      setHolders(emptyHolders);
      showSuccess(t('common.saved'));
      onClose();
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'vehicle-partnerships', vehicleId) });
    },
  });
  const percents = holders.map((item) => item.percent.trim());
  const chosen = holders.map((item) => item.partnerId);
  const valid = effective.trim() !== '' && chosen.every(Boolean) && new Set(chosen).size === chosen.length && activeSharesValid(percents, status);
  const total = sharePercentTotal(percents.map((value) => value || '0'));
  const partners = toOptions(dropdowns.data?.partners);
  const rows = history.data ?? [];
  return (
    <RequiredCheck notice={notice}>
    <BottomSheet
      visible={visible}
      title={t('masters.partnershipRow')}
      onClose={onClose}
      footer={manage ? (
        <>
          <Problem text={notice || message(save.error)} />
          <AppButton label={t('masters.save')} loading={save.isPending} disabled={!valid} onPress={() => send((done) => save.mutate(undefined, { onSettled: done }))} />
        </>
      ) : undefined}
    >
      <InfoNote text={t('masters.partnershipHelp')} />
      <InfoNote text={t('masters.capitalNote')} />
      {history.isLoading ? <SkeletonLoader rows={2} /> : null}
      {history.isError ? <ErrorState onRetry={() => { void history.refetch(); }} /> : null}
      {rows.length > 0 ? (
        <ListGroup>
          {rows.map((item) => (
            <ListItem
              key={String(item.id)}
              icon="partner"
              title={nestedName(item, 'partner') || t('masters.notLoaded')}
              subtitle={valueLabel(t, String(item.share_type ?? '')) || undefined}
              right={typeof item.share_percent === 'string' ? <AppText weight="semibold" tabular>{item.share_percent}%</AppText> : undefined}
            />
          ))}
        </ListGroup>
      ) : null}
      {manage ? (
        <>
          <FilterBar value={shareType} onChange={setShareType} options={[{ id: 'profit', label: t('masters.profitShare') }, { id: 'ownership', label: t('masters.ownershipShare') }]} />
          <FilterBar value={status} onChange={setStatus} options={[{ id: 'active', label: t('masters.active') }, { id: 'draft', label: t('masters.draft') }, { id: 'ended', label: t('masters.ended') }]} />
          {holders.map((holder, index) => (
            <View key={index} style={{ gap: layout.stackGap }}>
              <SelectInput
                searchable
                label={`${t('masters.partner')} ${index + 1}`}
                value={holder.partnerId}
                onChange={(partnerId) => setHolder(index, { partnerId })}
                options={partners.filter((item) => item.id === holder.partnerId || !chosen.includes(item.id))}
              />
              <AppInput label={`${t('masters.share')} ${index + 1}`} value={holder.percent} onChangeText={(percent) => setHolder(index, { percent })} keyboardType="decimal-pad" />
              {holders.length > 1 ? <RowAction label={`${t('masters.removePartner')} ${index + 1}`} onPress={() => setHolders((current) => current.filter((_item, at) => at !== index))} /> : null}
            </View>
          ))}
          <AppButton label={t('masters.addPartner')} variant="secondary" onPress={() => setHolders((current) => [...current, { partnerId: '', percent: '' }])} />
          <AppText weight="semibold" tabular>{`${t('masters.shareTotal')}: ${total ?? '—'}%`}</AppText>
          <DateField required label={t('masters.effective')} value={effective} onChange={setEffective} />
          {!valid && holders.some((item) => item.percent.trim() !== '') ? <AppText style={{ color: colors.error }}>{t('masters.partnershipHelp')}</AppText> : null}
        </>
      ) : null}
    </BottomSheet>
    </RequiredCheck>
  );
}

export function GroupMembersPanel({ groupId, manage, visible, onClose, onDraft }: DraftProps<'members'> & { groupId: number; manage: boolean }) {
  const { t } = useTranslation();
  const locale = usePreferenceStore((state) => state.locale);
  const client = useQueryClient();
  const { userId, companyId, authenticated } = useTenantScope();
  const [vehicleId, setVehicleId] = useState('');
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [notes, setNotes] = useState('');
  const { notice, setNotice, send } = useSheetSend();
  useDraftReport('members', [vehicleId, from, to, notes].some((value) => value !== ''), onDraft);
  const members = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'group-members', groupId),
    enabled: authenticated && visible,
    queryFn: async ({ signal }) => {
      const response = await api.request<{ vehicle_group: { members?: Record<string, unknown>[] } }>({ method: 'GET', path: `/vehicle-groups/${groupId}`, signal });
      return response.data.vehicle_group.members ?? [];
    },
    retry: false,
  });
  const dropdowns = useDropdowns(manage && visible);
  const [ending, setEnding] = useState<Record<string, unknown> | null>(null);
  const [endOn, setEndOn] = useState('');
  const end = useMutation({
    mutationFn: () => api.request({ method: 'POST', path: `/vehicle-groups/${groupId}/members/${String(ending?.id)}/end`, body: { effective_to: endOn } }),
    onSuccess: async () => {
      setEnding(null);
      setEndOn('');
      showSuccess(t('common.saved'));
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'group-members', groupId) });
    },
  });
  const add = useMutation({
    mutationFn: () => api.request({
      method: 'POST',
      path: `/vehicle-groups/${groupId}/members`,
      body: { vehicle_id: Number(vehicleId), effective_from: from, ...(to ? { effective_to: to } : {}), ...(notes.trim() ? { notes: notes.trim() } : {}) },
    }),
    onSuccess: async () => {
      setVehicleId('');
      setFrom('');
      setTo('');
      setNotes('');
      showSuccess(t('common.saved'));
      onClose();
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'group-members', groupId) });
    },
  });
  const rows = members.data ?? [];
  return (
    <RequiredCheck notice={notice}>
    <BottomSheet
      visible={visible}
      title={t('masters.groupVehicles')}
      onClose={onClose}
      footer={manage ? (
        <>
          <Problem text={notice || message(add.error)} />
          <AppButton label={t('masters.addToGroup')} loading={add.isPending} onPress={() => {
            if (!vehicleId || !from) {
              setNotice(t('validation.required'));
              return;
            }
            send((done) => add.mutate(undefined, { onSettled: done }));
          }} />
        </>
      ) : undefined}
    >
      {members.isLoading ? <SkeletonLoader rows={2} /> : null}
      {members.isError ? <ErrorState onRetry={() => { void members.refetch(); }} /> : null}
      {members.isSuccess && rows.length === 0 ? <AppText muted>{t('masters.noMembers')}</AppText> : null}
      {rows.length > 0 ? (
        <ListGroup>
          {rows.map((item) => (
            <ListItem
              key={String(item.id)}
              icon="vehicles"
              title={typeof item.vehicle_registration === 'string' ? item.vehicle_registration : t('masters.notLoaded')}
              subtitle={[item.effective_from, item.effective_to].filter((value): value is string => typeof value === 'string' && value !== '').map((value) => readableDate(value, locale)).join(' → ') || undefined}
              right={typeof item.status === 'string' ? <AppText muted>{valueLabel(t, item.status)}</AppText> : undefined}
              onPress={manage && item.status === 'active' && !item.effective_to ? () => { end.reset(); setEndOn(''); setEnding(item); } : undefined}
            />
          ))}
        </ListGroup>
      ) : null}
      {manage && ending ? (
        <AppCard style={{ gap: space.md }}>
          <AppText weight="semibold">{t('masters.endMembership')} · {String(ending.vehicle_registration ?? '')}</AppText>
          <AppText variant="caption" muted>{t('masters.endMembershipHelp')}</AppText>
          <DateField required label={t('masters.effectiveTo')} value={endOn} onChange={setEndOn} />
          <Problem text={message(end.error)} />
          <AppButton label={t('masters.endMembership')} variant="dangerSoft" loading={end.isPending} disabled={!endOn} onPress={() => send((done) => end.mutate(undefined, { onSettled: done }))} />
        </AppCard>
      ) : null}
      {manage ? (
        <>
          <InfoNote text={t('masters.groupHelp')} />
          <SelectInput required searchable label={t('masters.vehicle')} value={vehicleId} onChange={setVehicleId} options={toOptions(dropdowns.data?.vehicles)} />
          <DateField required label={t('masters.effective')} value={from} onChange={setFrom} />
          <DateField label={t('masters.effectiveTo')} value={to} onChange={setTo} clearable />
          <AppInput label={t('masters.notes')} value={notes} onChangeText={setNotes} />
        </>
      ) : null}
    </BottomSheet>
    </RequiredCheck>
  );
}
