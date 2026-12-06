import type { KitIconName } from '@/components/KitIcon';
import type { ReactNode } from 'react';
import { FlatList, RefreshControl, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';

import { AppButton } from '@/components/AppButton';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import type { Scene } from '@/components/Illustration';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { InfoNote } from '@/components/InfoNote';
import { GroupedRow, ListItem } from '@/components/ListItem';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { StatusBadge } from '@/components/StatusBadge';
import { loadRows } from '@/features/accounting/accountingApi';
import { readableDate } from '@/features/masters/presentation';
import { textOf } from '@/features/operations/contract';
import { statusTone, valueLabel } from '@/features/shared/labels';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useRefreshColors } from '@/theme/useRefreshColors';
import { layout, space } from '@/theme/tokens';
import { formatInr } from '@/utils/money';

const NAME_KEYS = ['name', 'journal_number', 'code', 'lender_name', 'provider_name', 'original_filename'] as const;
const DATE_KEYS = ['accounting_date', 'receipt_date', 'payment_date', 'expense_date'] as const;

const SCENES: [string, Scene][] = [
  ['vehicle-loans', 'loans'], ['cash-credit', 'cashCredit'], ['fixed-expenses', 'expenses'], ['fastag', 'fastag'],
];

const ICONS: [string, KitIconName][] = [
  ['/periods', 'trip'], ['vehicle-loans', 'loan'], ['cash-credit', 'cash-credit'], ['fixed-expenses', 'expense'], ['fastag', 'toll'], ['chart', 'chart-accounts'],
];

export function RecordList({
  title,
  path,
  collection,
  allowed,
  createHref,
  detailHref,
  moneyKey,
  subtitle,
  footer,
}: {
  title: string;
  path: string;
  collection: string;
  allowed: boolean;
  createHref?: string;
  detailHref?: (id: number) => string;
  moneyKey?: string;
  /** A rule or caveat about this list, shown above it. */
  subtitle?: string;
  /** Extra controls pinned under the list. */
  footer?: ReactNode;
}) {
  const { t } = useTranslation();
  const refreshColors = useRefreshColors();
  const router = useRouter();
  const locale = usePreferenceStore((state) => state.locale);
  const { userId, companyId, authenticated } = useTenantScope();
  const list = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'accounting-list', path),
    enabled: allowed && authenticated,
    queryFn: ({ signal }) => loadRows(path, collection, signal),
    retry: false,
  });
  const icon = ICONS.find(([part]) => path.includes(part))?.[1] ?? 'document';
  const header = { title, fallback: '/(app)/accounts' as const, icon };
  if (!allowed) {
    return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  }
  const items = list.data ?? [];
  const openNew = createHref ? () => router.push(createHref as '/(app)/accounts/chart') : undefined;
  const controls = footer || openNew ? (
    <>
      {footer}
      {openNew ? <AppButton label={t('masters.add')} trailing="›" onPress={openNew} /> : null}
    </>
  ) : undefined;
  return (
    <AppScreen header={header} padded={false} footer={controls}>
      <FlatList
        data={items}
        keyExtractor={(item) => String(item.id)}
        keyboardShouldPersistTaps="handled"
        refreshControl={<RefreshControl {...refreshColors} refreshing={list.isRefetching} onRefresh={() => { void list.refetch(); }} />}
        contentContainerStyle={{ padding: layout.screenPadding }}
        ListHeaderComponent={
          <View style={{ gap: layout.stackGap, paddingBottom: subtitle || list.isLoading || list.isError || (list.isSuccess && items.length === 0) ? space.md : 0 }}>
            {subtitle ? <InfoNote text={subtitle} /> : null}
            {list.isLoading ? <SkeletonLoader /> : null}
            {list.isError ? <ErrorState onRetry={() => { void list.refetch(); }} /> : null}
            {list.isSuccess && items.length === 0 ? <EmptyState scene={SCENES.find(([part]) => path.includes(part))?.[1] ?? 'accounting'} title={t('ops.emptyTitle')} body={t('ops.emptyBody')} /> : null}
          </View>
        }
        renderItem={({ item, index }) => {
          // Built-in accounts carry their Hindi and Gujarati names.
          const name = textOf(item, `name_${locale}`) || NAME_KEYS.map((key) => textOf(item, key)).find(Boolean) || `#${String(item.id)}`;
          const date = DATE_KEYS.map((key) => textOf(item, key)).find(Boolean) ?? '';
          const kinds = [textOf(item, 'classification'), textOf(item, 'account_type')].filter(Boolean).map((value) => valueLabel(t, value));
          const details = [...kinds, date ? readableDate(date, locale) : '', textOf(item, 'description')].filter(Boolean).join(' · ');
          const money = moneyKey ? textOf(item, moneyKey) : '';
          const status = textOf(item, 'status');
          const badge = status ? <StatusBadge label={valueLabel(t, status)} tone={statusTone(status)} /> : null;
          return (
            <GroupedRow index={index} count={items.length}>
              <ListItem
                icon={icon}
                title={name}
                subtitle={details || undefined}
                right={money || badge ? (
                  <View style={{ alignItems: 'flex-end', gap: space.xs }}>
                    {money ? <AppText weight="semibold" tabular>{formatInr(money)}</AppText> : null}
                    {badge}
                  </View>
                ) : undefined}
                onPress={detailHref ? () => router.push(detailHref(Number(item.id)) as '/(app)/accounts/chart') : undefined}
              />
            </GroupedRow>
          );
        }}
      />
    </AppScreen>
  );
}
