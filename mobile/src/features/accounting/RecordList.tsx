import { FlatList, Pressable, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { AppButton } from '@/components/AppButton';
import { AppText } from '@/components/AppText';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { LoadingState } from '@/components/LoadingState';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { loadRows } from '@/features/accounting/accountingApi';
import { textOf } from '@/features/operations/contract';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useTheme } from '@/theme/ThemeProvider';
import { radius } from '@/theme/tokens';
import { formatInr } from '@/utils/money';

export function RecordList({
  title,
  path,
  collection,
  allowed,
  createHref,
  detailHref,
  moneyKey,
  subtitle,
}: {
  title: string;
  path: string;
  collection: string;
  allowed: boolean;
  createHref?: string;
  detailHref?: (id: number) => string;
  moneyKey?: string;
  subtitle?: string;
}) {
  const { t } = useTranslation();
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const { colors } = useTheme();
  const { userId, companyId, authenticated } = useTenantScope();
  const list = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'accounting-list', path),
    enabled: allowed && authenticated,
    queryFn: ({ signal }) => loadRows(path, collection, signal),
    retry: false,
  });
  if (!allowed) {
    return <View style={{ flex: 1, backgroundColor: colors.background, padding: 18, paddingTop: insets.top + 12 }}><PermissionDeniedState onBack={() => router.back()} /></View>;
  }
  const items = list.data ?? [];
  return (
    <View style={{ flex: 1, backgroundColor: colors.background }}>
      <FlatList
        data={items}
        keyExtractor={(item) => String(item.id)}
        contentContainerStyle={{ padding: 18, paddingTop: insets.top + 12, paddingBottom: 28 + insets.bottom, gap: 12 }}
        ListHeaderComponent={
          <View style={{ gap: 8 }}>
            <AppText weight="bold" style={{ fontSize: 28 }}>{title}</AppText>
            {subtitle ? <AppText muted>{subtitle}</AppText> : null}
            {list.isLoading ? <LoadingState /> : null}
            {list.isError ? <ErrorState onRetry={() => { void list.refetch(); }} /> : null}
            {!list.isLoading && items.length === 0 && !list.isError ? <EmptyState title={t('ops.emptyTitle')} body={t('ops.emptyBody')} /> : null}
          </View>
        }
        renderItem={({ item }) => {
          const money = moneyKey ? textOf(item, moneyKey) : '';
          const body = (
            <View style={{ backgroundColor: colors.card, borderRadius: radius.card, borderWidth: 1, borderColor: colors.line, padding: 16, gap: 4 }}>
              <AppText weight="semibold">{textOf(item, 'name') || textOf(item, 'code') || textOf(item, 'lender_name') || textOf(item, 'provider_name') || textOf(item, 'original_filename') || `#${String(item.id)}`}</AppText>
              {textOf(item, 'classification') ? <AppText muted>{textOf(item, 'classification')}</AppText> : null}
              {textOf(item, 'account_type') ? <AppText muted>{textOf(item, 'account_type')}</AppText> : null}
              {textOf(item, 'status') ? <AppText muted>{textOf(item, 'status')}</AppText> : null}
              {money ? <AppText>{formatInr(money)}</AppText> : null}
            </View>
          );
          if (!detailHref) {
            return body;
          }
          return <Pressable accessibilityRole="button" onPress={() => router.push(detailHref(Number(item.id)) as '/(app)/accounts/chart')}>{body}</Pressable>;
        }}
      />
      {createHref ? <View style={{ padding: 18 }}><AppButton label={t('masters.add')} onPress={() => router.push(createHref as '/(app)/accounts/chart')} /></View> : null}
    </View>
  );
}
