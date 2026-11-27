import { FlatList, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { api } from '@/api/runtime';
import type { ClassifiedError } from '@/api/errors';
import { AppText } from '@/components/AppText';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { LoadingState } from '@/components/LoadingState';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { asRecord } from '@/features/masters/contract';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useTheme } from '@/theme/ThemeProvider';
import { radius } from '@/theme/tokens';

export default function ExpirationsRoute() {
  const { t } = useTranslation();
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const { colors } = useTheme();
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
  return (
    <View style={{ flex: 1, backgroundColor: colors.background, paddingTop: insets.top + 12, paddingHorizontal: 18 }}>
      <AppText weight="bold" style={{ fontSize: 28 }}>{t('masters.expirations')}</AppText>
      <AppText muted>{t('masters.expirationsSubtitle')}</AppText>
      {query.isLoading ? <LoadingState /> : null}
      {error?.kind === 'forbidden' ? <PermissionDeniedState onBack={() => router.back()} /> : null}
      {error && error.kind !== 'forbidden' ? <ErrorState onRetry={() => void query.refetch()} /> : null}
      {query.isSuccess ? (
        <FlatList
          data={query.data}
          keyExtractor={(item, index) => {
            const row = asRecord(item);
            return `${row?.scope ?? 'doc'}-${row?.id ?? index}`;
          }}
          ListEmptyComponent={<EmptyState title={t('masters.emptyTitle')} body={t('masters.noExpiry')} />}
          renderItem={({ item }) => {
            const row = asRecord(item);
            if (!row) {
              return null;
            }
            const vehicle = asRecord(row.vehicle);
            const driver = asRecord(row.driver);
            const name = typeof vehicle?.registration_number === 'string' ? vehicle.registration_number : typeof driver?.name === 'string' ? driver.name : '';
            return (
              <View style={{ marginTop: 12, backgroundColor: colors.card, borderRadius: radius.card, borderWidth: 1, borderColor: colors.line, padding: 14, gap: 4 }}>
                <AppText weight="semibold">{String(row.document_type ?? '')}</AppText>
                <AppText muted>{name}</AppText>
                <AppText>{String(row.expires_on ?? '')}{row.is_expired === true ? ` • ${t('masters.ended')}` : ''}</AppText>
              </View>
            );
          }}
        />
      ) : null}
    </View>
  );
}
