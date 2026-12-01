import { AppScreen } from '@/components/AppScreen';
import { useEffect, useState } from 'react';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQueryClient } from '@tanstack/react-query';

import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { ErrorState } from '@/components/ErrorState';
import { FactRows } from '@/components/FactRows';
import { FinancialSummaryCard } from '@/components/FinancialSummaryCard';
import { InfoNote } from '@/components/InfoNote';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { loadObject, recordOf } from '@/features/accounting/accountingApi';
import { canReadStatement, hasPermission, liveProviderEnabled, type StatementKind } from '@/features/accounting/contract';
import { textOf } from '@/features/operations/contract';
import { readClassified } from '@/features/operations/operationsApi';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { formatInr } from '@/utils/money';

export function StatementScreen({ kind, id }: { kind: StatementKind; id: number }) {
  const { t } = useTranslation();
  const router = useRouter();
  const { userId, companyId, permissions, authenticated } = useTenantScope();
  const allowed = authenticated && canReadStatement(kind, permissions);
  const path = kind === 'payment'
    ? `/accounting/payment-accounts/${id}/statement`
    : kind === 'fastag'
      ? `/accounting/fastag-accounts/${id}/statement`
      : `/accounting/partner-capital-accounts/${id}/statement`;
  const client = useQueryClient();
  const scopeKey = `${userId ?? ''}:${companyId ?? ''}:${kind}:${id}`;
  const [attempt, setAttempt] = useState(0);
  const [snapshot, setSnapshot] = useState<{ key: string; data?: Record<string, unknown>; error?: unknown } | null>(null);
  useEffect(() => {
    if (!allowed) {
      return;
    }
    let active = true;
    void client.fetchQuery({
      queryKey: tenantKey({ userId, companyId }, 'statement', kind, id),
      queryFn: ({ signal }) => loadObject(path, signal),
      retry: false,
    }).then(
      (data) => {
        if (active) {
          setSnapshot({ key: scopeKey, data });
        }
      },
      (error: unknown) => {
        if (active) {
          setSnapshot({ key: scopeKey, error });
        }
      },
    );
    return () => {
      active = false;
    };
  }, [allowed, attempt, client, companyId, id, kind, path, scopeKey, userId]);
  const statement = snapshot?.key === scopeKey ? snapshot : null;

  const header = { title: t('accounts.statement'), fallback: '/(app)/accounts' as const, icon: 'reports' as const };
  if (!allowed) {
    return (
      <AppScreen header={header}>
        <PermissionDeniedState onBack={() => router.back()} />
      </AppScreen>
    );
  }

  const error = readClassified(statement?.error);
  if (!statement) {
    return (
      <AppScreen header={header}>
        <SkeletonLoader variant="detail" />
      </AppScreen>
    );
  }
  if (statement.error || !statement.data) {
    if (error?.kind === 'forbidden' || error?.kind === 'not_found' || error?.kind === 'unauthenticated' || error?.code === 'identity_changed') {
      return (
        <AppScreen header={header}>
          <PermissionDeniedState onBack={() => router.back()} />
        </AppScreen>
      );
    }
    return (
      <AppScreen header={header}>
        <ErrorState onRetry={() => setAttempt((value) => value + 1)} />
      </AppScreen>
    );
  }

  const data = statement.data;
  const balance = kind === 'fastag' ? textOf(data, 'calculated_balance') : '';
  const capital = recordOf(data.capital_statement);
  const headline = balance
    ? { label: t('accounts.balance'), value: formatInr(balance) }
    : capital
      ? { label: t('accounts.closing'), value: formatInr(textOf(capital, 'balance')) }
      : null;
  const opening = textOf(data, 'opening_balance')
    ? data.opening_balance_known === false ? t('accounts.unknown') : formatInr(textOf(data, 'opening_balance'))
    : '';
  const manageWallet = kind === 'fastag' && hasPermission(permissions, 'fastag.manage');
  const entry = (name: 'recharge' | 'toll') => () => router.push({ pathname: '/(app)/accounts/entry', params: { kind: name, account: String(id) } });
  return (
    <AppScreen
      scroll
      header={header}
      footer={manageWallet ? (
        <>
          <AppButton label={t('accounts.form.recharge')} trailing="›" onPress={entry('recharge')} />
          <AppButton label={t('accounts.form.toll')} variant="secondary" onPress={entry('toll')} />
        </>
      ) : undefined}
    >
      {kind === 'fastag' && !liveProviderEnabled() ? <InfoNote text={t('accounts.liveFastagOff')} /> : null}
      {headline ? <FinancialSummaryCard artwork={false} label={headline.label} value={headline.value} /> : null}
      {opening ? <AppCard><FactRows facts={[{ label: t('accounts.opening'), value: opening }]} /></AppCard> : null}
      <InfoNote text={t('accounts.statementRows')} />
    </AppScreen>
  );
}
