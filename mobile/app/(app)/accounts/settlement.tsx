import { useState } from 'react';
import { ScrollView, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { AppInput } from '@/components/AppInput';
import { AppText } from '@/components/AppText';
import { ErrorState } from '@/components/ErrorState';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { loadObject, recordOf } from '@/features/accounting/accountingApi';
import { hasPermission } from '@/features/accounting/contract';
import { textOf } from '@/features/operations/contract';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useTheme } from '@/theme/ThemeProvider';
import { formatInr } from '@/utils/money';

export default function SettlementRoute() {
  const { t } = useTranslation();
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const { colors } = useTheme();
  const { userId, companyId, permissions, authenticated } = useTenantScope();
  const [tripId, setTripId] = useState('');
  const allowed = authenticated && hasPermission(permissions, 'trips.commercial.read');
  const settlement = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'advance-settlement', tripId),
    enabled: allowed && tripId.trim() !== '',
    queryFn: async ({ signal }) => recordOf((await loadObject(`/trips/${tripId.trim()}/advance-settlement`, signal)).advance_settlement),
    retry: false,
  });
  if (!allowed) {
    return <View style={{ flex: 1, backgroundColor: colors.background, padding: 18, paddingTop: insets.top + 12 }}><PermissionDeniedState onBack={() => router.back()} /></View>;
  }
  const row = settlement.data;
  return (
    <ScrollView keyboardShouldPersistTaps="handled" style={{ flex: 1, backgroundColor: colors.background }} contentContainerStyle={{ padding: 18, paddingTop: insets.top + 12, gap: 10 }}>
      <AppText weight="bold" style={{ fontSize: 28 }}>{t('accounts.settlement')}</AppText>
      <AppText muted>{t('ops.notExpense')}</AppText>
      <AppInput label={t('ops.tripsTitle')} value={tripId} onChangeText={setTripId} keyboardType="number-pad" />
      {settlement.isError ? <ErrorState onRetry={() => { void settlement.refetch(); }} /> : null}
      {!settlement.isError && row ? (
        <View style={{ gap: 4 }}>
          <AppText>{t('ops.advanceTotal')} {formatInr(textOf(row, 'total_advance_amount'))}</AppText>
          <AppText>{t('ops.approvedExpenses')} {formatInr(textOf(row, 'total_actual_expense_amount'))}</AppText>
          <AppText>{t('ops.reimbursable')} {formatInr(textOf(row, 'reimbursement_payable_amount'))}</AppText>
          <AppText>{t('ops.recoverable')} {formatInr(textOf(row, 'outstanding_amount'))}</AppText>
        </View>
      ) : null}
    </ScrollView>
  );
}
