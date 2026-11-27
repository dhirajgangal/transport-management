import { useState } from 'react';
import { ScrollView, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { AppInput } from '@/components/AppInput';
import { AppText } from '@/components/AppText';
import { ErrorState } from '@/components/ErrorState';
import { LoadingState } from '@/components/LoadingState';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { loadObject, recordOf } from '@/features/accounting/accountingApi';
import { canReadAccounting } from '@/features/accounting/contract';
import { ChoiceChips } from '@/features/operations/ChoiceChips';
import { textOf } from '@/features/operations/contract';
import { loadDropdowns } from '@/features/masters/masterApi';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useTheme } from '@/theme/ThemeProvider';
import { formatInr } from '@/utils/money';

export function LedgerScreen({ side }: { side: 'party' | 'pump' }) {
  const { t } = useTranslation();
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const { colors } = useTheme();
  const { userId, companyId, permissions, authenticated } = useTenantScope();
  const allowed = authenticated && (canReadAccounting(permissions) || permissions.includes(side === 'party' ? 'ledger.party.manage' : 'ledger.pump.manage'));
  const options = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'masters-dropdowns'),
    enabled: allowed,
    queryFn: ({ signal }) => loadDropdowns(signal),
    retry: false,
  });
  const [selected, setSelected] = useState('');
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const ledger = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'ledger', side, selected, from, to),
    enabled: allowed && selected !== '',
    queryFn: async ({ signal }) => {
      const params = new URLSearchParams();
      if (from.trim()) params.set('from', from.trim());
      if (to.trim()) params.set('to', to.trim());
      const query = params.toString();
      const path = side === 'party'
        ? `/accounting/parties/${selected}/ledger${query ? `?${query}` : ''}`
        : `/accounting/fuel-pumps/${selected}/ledger${query ? `?${query}` : ''}`;
      return loadObject(path, signal);
    },
    retry: false,
  });
  if (!allowed) {
    return <View style={{ flex: 1, backgroundColor: colors.background, padding: 18, paddingTop: insets.top + 12 }}><PermissionDeniedState onBack={() => router.back()} /></View>;
  }
  const statement = ledger.isError ? null : recordOf(ledger.data?.ledger);
  const lines = Array.isArray(statement?.lines) ? statement.lines : [];
  const choices = (side === 'party' ? options.data?.parties : options.data?.fuel_pumps) ?? [];
  return (
    <ScrollView style={{ flex: 1, backgroundColor: colors.background }} contentContainerStyle={{ padding: 18, paddingTop: insets.top + 12, paddingBottom: 28 + insets.bottom, gap: 12 }}>
      <AppText weight="bold" style={{ fontSize: 28 }}>{side === 'party' ? t('accounts.partyLedger') : t('accounts.pumpLedger')}</AppText>
      <ChoiceChips value={selected} onChange={setSelected} options={choices.map((item) => ({ id: String(item.id), label: item.label }))} />
      <AppInput label={t('ops.startDate')} value={from} onChangeText={setFrom} placeholder={t('ops.dateHint')} autoCapitalize="none" />
      <AppInput label={t('ops.endDate')} value={to} onChangeText={setTo} placeholder={t('ops.dateHint')} autoCapitalize="none" />
      {ledger.isLoading ? <LoadingState /> : null}
      {ledger.isError ? <ErrorState onRetry={() => { void ledger.refetch(); }} /> : null}
      {statement ? (
        <View style={{ gap: 6 }}>
          <AppText>{t('accounts.closing')} {formatInr(textOf(statement, side === 'party' ? 'outstanding_receivables' : 'outstanding_payable'))}</AppText>
          <AppText muted>{formatInr(textOf(statement, side === 'party' ? 'closing_balance' : 'closing_payable_balance'))}</AppText>
          {lines.map((line, index) => {
            const row = recordOf(line);
            if (!row) return null;
            return <AppText key={`${textOf(row, 'date')}-${index}`}>{textOf(row, 'date')} {textOf(row, 'reference')} {formatInr(textOf(row, 'debit'))} / {formatInr(textOf(row, 'credit'))}</AppText>;
          })}
        </View>
      ) : null}
    </ScrollView>
  );
}
