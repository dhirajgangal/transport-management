import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';

import { isFeatureRefusal } from '@/api/errors';
import { AppText } from '@/components/AppText';
import { InfoNote } from '@/components/InfoNote';
import { ListGroup, ListItem } from '@/components/ListItem';
import { SectionHeader } from '@/components/SectionHeader';
import { loadObject } from '@/features/accounting/accountingApi';
import { canReadAccounting, unallocatedCounts } from '@/features/accounting/contract';
import type { Operations } from '@/features/home/dashboardData';
import { canManageTrips } from '@/features/operations/contract';
import { REPORT_READS } from '@/features/subscription/features';
import { useFeatures } from '@/features/subscription/useFeatures';
import type { KitIconName } from '@/components/KitIcon';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';

type Item = { key: string; icon: KitIconName; title: string; count: number; href: string };

/** Only things with something actually waiting, each shown only to a role that can act on it. */
export function PendingSection({ operations, showCompleted }: { operations: Operations | undefined; showCompleted: boolean }) {
  const { t } = useTranslation();
  const router = useRouter();
  const { userId, companyId, permissions, authenticated } = useTenantScope();
  const scope = { userId, companyId };
  const documents = useQuery({
    queryKey: tenantKey(scope, 'dashboard', 'expirations'),
    enabled: authenticated && (permissions.includes('masters.read') || permissions.includes('masters.manage')),
    queryFn: async ({ signal }) => {
      const rows = (await loadObject('/documents/expirations?days=30', signal)).documents;
      return Array.isArray(rows) ? rows.length : 0;
    },
    retry: false,
  });
  const features = useFeatures();
  const mayUnallocated = features.has(...REPORT_READS.unallocated);
  const unallocated = useQuery({
    queryKey: tenantKey(scope, 'dashboard', 'unallocated'),
    enabled: authenticated && canReadAccounting(permissions) && features.ready && mayUnallocated,
    queryFn: async ({ signal }) => {
      const data = (await loadObject('/accounting/reports/unallocated', signal)).unallocated;
      return unallocatedCounts(data && typeof data === 'object' ? (data as Record<string, unknown>) : null);
    },
    retry: false,
  });
  const waiting = mayUnallocated && unallocated.isSuccess ? unallocated.data : undefined;
  const failed = documents.isError || (mayUnallocated && unallocated.isError && !isFeatureRefusal(unallocated.error));
  const status = operations?.trips_by_status;
  const manage = canManageTrips(permissions);
  const all: Item[] = [
    { key: 'verify', icon: 'trip', title: t('dash.toVerify'), count: manage && showCompleted ? status?.completed ?? 0 : 0, href: '/(app)/trips?status=completed' },
    { key: 'draft', icon: 'driver', title: t('dash.toAssign'), count: manage ? status?.draft ?? 0 : 0, href: '/(app)/trips?status=draft' },
    { key: 'documents', icon: 'document', title: t('dash.expiring'), count: documents.data ?? 0, href: '/(app)/masters/expirations' },
    { key: 'receipts', icon: 'wallet', title: t('dash.unallocatedReceipts'), count: waiting?.receipts ?? 0, href: '/(app)/accounts/unallocated' },
    { key: 'payments', icon: 'wallet', title: t('dash.unallocatedPayments'), count: waiting?.payments ?? 0, href: '/(app)/accounts/unallocated' },
  ];
  const items = all.filter((item) => item.count > 0);
  if (items.length === 0) {
    return status && !failed ? <InfoNote text={t('dash.nothingPending')} /> : null;
  }
  return (
    <>
      <SectionHeader title={t('dash.pending')} />
      <ListGroup>
        {items.map((item) => (
          <ListItem
            key={item.key}
            icon={item.icon}
            title={item.title}
            right={<AppText variant="heading" tabular>{String(item.count)}</AppText>}
            onPress={() => router.push(item.href as Parameters<typeof router.push>[0])}
          />
        ))}
      </ListGroup>
    </>
  );
}
