import { useEffect, useState } from 'react';
import { ScrollView, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQueryClient } from '@tanstack/react-query';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { AppButton } from '@/components/AppButton';
import { AppText } from '@/components/AppText';
import { ErrorState } from '@/components/ErrorState';
import { LoadingState } from '@/components/LoadingState';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { loadObject, recordOf } from '@/features/accounting/accountingApi';
import { canReadStatement, hasPermission, liveProviderEnabled, type StatementKind } from '@/features/accounting/contract';
import { textOf } from '@/features/operations/contract';
import { readClassified } from '@/features/operations/operationsApi';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useTheme } from '@/theme/ThemeProvider';
import { formatInr } from '@/utils/money';

export function StatementScreen({ kind, id }: { kind: StatementKind; id: number }) {
  const { t } = useTranslation();
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const { colors } = useTheme();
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

  if (!allowed) {
    return (
      <View style={{ flex: 1, backgroundColor: colors.background, padding: 18, paddingTop: insets.top + 12 }}>
        <PermissionDeniedState onBack={() => router.back()} />
      </View>
    );
  }

  const error = readClassified(statement?.error);
  if (!statement) {
    return (
      <View style={{ flex: 1, backgroundColor: colors.background, paddingTop: insets.top }}>
        <LoadingState />
      </View>
    );
  }
  if (statement.error || !statement.data) {
    if (error?.kind === 'forbidden' || error?.kind === 'not_found' || error?.kind === 'unauthenticated' || error?.code === 'identity_changed') {
      return (
        <View style={{ flex: 1, backgroundColor: colors.background, padding: 18, paddingTop: insets.top + 12 }}>
          <PermissionDeniedState onBack={() => router.back()} />
        </View>
      );
    }
    return (
      <View style={{ flex: 1, backgroundColor: colors.background, padding: 18, paddingTop: insets.top + 12 }}>
        <ErrorState onRetry={() => setAttempt((value) => value + 1)} />
      </View>
    );
  }

  const data = statement.data;
  const balance = kind === 'fastag' ? textOf(data, 'calculated_balance') : '';
  const capital = recordOf(data.capital_statement);
  return (
    <ScrollView style={{ flex: 1, backgroundColor: colors.background }} contentContainerStyle={{ padding: 18, paddingTop: insets.top + 12, gap: 10 }}>
      <AppText weight="bold" style={{ fontSize: 28 }}>{t('accounts.statement')}</AppText>
      {kind === 'fastag' && !liveProviderEnabled() ? <AppText muted>{t('accounts.liveFastagOff')}</AppText> : null}
      {balance ? <AppText>{t('accounts.balance')} {formatInr(balance)}</AppText> : null}
      {textOf(data, 'opening_balance') ? <AppText muted>{t('accounts.opening')} {data.opening_balance_known === false ? t('accounts.unknown') : formatInr(textOf(data, 'opening_balance'))}</AppText> : null}
      {capital ? <AppText>{t('accounts.closing')} {formatInr(textOf(capital, 'balance'))}</AppText> : null}
      {kind === 'fastag' && hasPermission(permissions, 'fastag.manage') ? (
        <View style={{ gap: 8 }}>
          <AppButton label={t('accounts.form.recharge')} onPress={() => router.push({ pathname: '/(app)/accounts/entry', params: { kind: 'recharge', account: String(id) } })} />
          <AppButton label={t('accounts.form.toll')} variant="secondary" onPress={() => router.push({ pathname: '/(app)/accounts/entry', params: { kind: 'toll', account: String(id) } })} />
        </View>
      ) : null}
      <AppButton label={t('common.back')} variant="secondary" onPress={() => router.back()} />
    </ScrollView>
  );
}
