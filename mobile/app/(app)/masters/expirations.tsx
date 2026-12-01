import { FlatList, RefreshControl, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';

import { api } from '@/api/runtime';
import type { ClassifiedError } from '@/api/errors';
import { AppScreen } from '@/components/AppScreen';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { GroupedRow, ListItem } from '@/components/ListItem';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { StatusBadge } from '@/components/StatusBadge';
import { asRecord } from '@/features/masters/contract';
import { readableDate } from '@/features/masters/presentation';
import { valueLabel } from '@/features/shared/labels';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useTheme } from '@/theme/ThemeProvider';
import { layout } from '@/theme/tokens';

export default function ExpirationsRoute() {
  const { t } = useTranslation();
  const router = useRouter();
  const { colors } = useTheme();
  const locale = usePreferenceStore((state) => state.locale);
  const { userId, companyId, authenticated } = useTenantScope();
  const query = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'document-expirations'),
    enabled: authenticated,
    queryFn: async ({ signal }) => {
      const response = await api.request<{ documents: unknown[] }>({ method: 'GET', path: '/documents/expirations', signal });
      return response.data.documents ?? [];
    },
    retry: false,
  });
  const error = query.error as ClassifiedError | null;
  const rows = (query.data ?? []).map(asRecord).filter((row): row is Record<string, unknown> => row !== null);
  return (
    <AppScreen padded={false} header={{ title: t('masters.expirations'), subtitle: t('masters.expirationsSubtitle'), fallback: '/(app)/more', icon: 'document' }}>
      <FlatList
        data={rows}
        // Vehicle and driver documents are numbered separately.
        keyExtractor={(row, index) => `${String(row.scope ?? 'doc')}-${String(row.id ?? index)}`}
        refreshControl={<RefreshControl refreshing={query.isRefetching} onRefresh={() => { void query.refetch(); }} tintColor={colors.primary} colors={[colors.primary]} />}
        contentContainerStyle={{ padding: layout.screenPadding }}
        ListHeaderComponent={
          <View style={{ gap: layout.stackGap }}>
            {query.isLoading ? <SkeletonLoader /> : null}
            {error?.kind === 'forbidden' ? <PermissionDeniedState onBack={() => router.back()} /> : null}
            {error && error.kind !== 'forbidden' ? <ErrorState onRetry={() => void query.refetch()} /> : null}
            {query.isSuccess && rows.length === 0 ? <EmptyState title={t('masters.emptyTitle')} body={t('masters.noExpiry')} /> : null}
          </View>
        }
        renderItem={({ item, index }) => {
          const vehicle = asRecord(item.vehicle);
          const driver = asRecord(item.driver);
          const name = typeof vehicle?.registration_number === 'string' ? vehicle.registration_number : typeof driver?.name === 'string' ? driver.name : '';
          const expires = typeof item.expires_on === 'string' ? readableDate(item.expires_on, locale) : '';
          const expired = item.is_expired === true;
          return (
            <GroupedRow index={index} count={rows.length}>
              <ListItem
                icon="document"
                title={valueLabel(t, String(item.document_type ?? ''))}
                subtitle={[name, expires].filter(Boolean).join(' · ') || undefined}
                right={<StatusBadge label={t(expired ? 'masters.expired' : 'masters.expiring')} tone={expired ? 'error' : 'warning'} />}
              />
            </GroupedRow>
          );
        }}
      />
    </AppScreen>
  );
}
