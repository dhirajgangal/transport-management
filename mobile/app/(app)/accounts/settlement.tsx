import { AppScreen } from '@/components/AppScreen';
import { useState } from 'react';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';

import { AppCard } from '@/components/AppCard';
import { AppInput } from '@/components/AppInput';
import { ErrorState } from '@/components/ErrorState';
import { FactRows } from '@/components/FactRows';
import { InfoNote } from '@/components/InfoNote';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { loadObject, recordOf } from '@/features/accounting/accountingApi';
import { hasPermission } from '@/features/accounting/contract';
import { textOf } from '@/features/operations/contract';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { formatInr } from '@/utils/money';

export default function SettlementRoute() {
  const { t } = useTranslation();
  const router = useRouter();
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
    return <AppScreen header={{ title: t('accounts.settlement'), fallback: '/(app)/accounts', icon: 'reports' }}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  }
  const row = settlement.data;
  return (
    <AppScreen scroll header={{ title: t('accounts.settlement'), fallback: '/(app)/accounts', icon: 'reports' }}>
      <InfoNote text={t('ops.notExpense')} />
      <AppCard>
        <AppInput label={t('ops.tripNumberId')} value={tripId} onChangeText={setTripId} keyboardType="number-pad" />
      </AppCard>
      {settlement.isLoading ? <SkeletonLoader rows={2} /> : null}
      {settlement.isError ? <ErrorState onRetry={() => { void settlement.refetch(); }} /> : null}
      {!settlement.isError && row ? (
        <AppCard>
          <FactRows
            facts={[
              { label: t('ops.advanceTotal'), value: formatInr(textOf(row, 'total_advance_amount')) },
              { label: t('ops.approvedExpenses'), value: formatInr(textOf(row, 'total_actual_expense_amount')) },
              { label: t('ops.reimbursable'), value: formatInr(textOf(row, 'reimbursement_payable_amount')) },
              { label: t('ops.recoverable'), value: formatInr(textOf(row, 'outstanding_amount')) },
            ]}
          />
        </AppCard>
      ) : null}
    </AppScreen>
  );
}
