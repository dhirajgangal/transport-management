import { ScrollView, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { AppButton } from '@/components/AppButton';
import { AppText } from '@/components/AppText';
import { ErrorState } from '@/components/ErrorState';
import { LoadingState } from '@/components/LoadingState';
import { loadObject, recordOf } from '@/features/accounting/accountingApi';
import { hasPermission, liveProviderEnabled } from '@/features/accounting/contract';
import { textOf } from '@/features/operations/contract';
import { useSessionStore } from '@/stores/sessionStore';
import { useTheme } from '@/theme/ThemeProvider';
import { formatInr } from '@/utils/money';

export function StatementScreen({ kind, id }: { kind: 'payment' | 'fastag' | 'capital'; id: number }) {
  const { t } = useTranslation();
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const { colors } = useTheme();
  const permissions = useSessionStore((state) => state.active?.permissions ?? []);
  const path = kind === 'payment'
    ? `/accounting/payment-accounts/${id}/statement`
    : kind === 'fastag'
      ? `/accounting/fastag-accounts/${id}/statement`
      : `/accounting/partner-capital-accounts/${id}/statement`;
  const statement = useQuery({
    queryKey: ['statement', kind, id],
    queryFn: ({ signal }) => loadObject(path, signal),
    retry: false,
  });
  const data = statement.data ?? {};
  const balance = kind === 'fastag' ? textOf(data, 'calculated_balance') : '';
  const capital = recordOf(data.capital_statement);
  return (
    <ScrollView style={{ flex: 1, backgroundColor: colors.background }} contentContainerStyle={{ padding: 18, paddingTop: insets.top + 12, gap: 10 }}>
      <AppText weight="bold" style={{ fontSize: 28 }}>{t('accounts.statement')}</AppText>
      {kind === 'fastag' && !liveProviderEnabled() ? <AppText muted>{t('accounts.liveFastagOff')}</AppText> : null}
      {statement.isLoading ? <LoadingState /> : null}
      {statement.isError ? <ErrorState onRetry={() => { void statement.refetch(); }} /> : null}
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
