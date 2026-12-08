import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { ListGroup, ListItem } from '@/components/ListItem';
import { useTenantScope } from '@/session/useTenantScope';

export type HistorySubject = 'trip' | 'diesel_entry' | 'trip_expense' | 'vehicle' | 'driver' | 'party' | 'fuel_pump';

/** One row on a record, for owners: who added and changed it. */
export function HistoryLink({ subject, id }: { subject: HistorySubject; id: number | string }) {
  const { t } = useTranslation();
  const router = useRouter();
  const { permissions } = useTenantScope();
  if (!permissions.includes('company.activity.read')) return null;
  return (
    <ListGroup>
      <ListItem icon="document" title={t('activity.history')} onPress={() => router.push(`/(app)/activity?subject=${subject}&id=${id}` as Parameters<typeof router.push>[0])} />
    </ListGroup>
  );
}
