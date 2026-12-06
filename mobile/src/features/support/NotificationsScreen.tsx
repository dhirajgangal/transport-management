import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { api } from '@/api/runtime';
import { saasApi, type Notice } from '@/api/saas';
import { AppButton } from '@/components/AppButton';
import { AppScreen } from '@/components/AppScreen';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { InfoNote } from '@/components/InfoNote';
import { ListGroup, ListItem } from '@/components/ListItem';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { StatusBadge } from '@/components/StatusBadge';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { formatBusinessDate } from '@/utils/money';

const TYPES = ['support_reply', 'subscription_lifecycle', 'payment_pending', 'expiry_reminder'] as const;

export function NotificationsScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const client = useQueryClient();
  const locale = usePreferenceStore((state) => state.locale);
  const { userId, companyId, role, authenticated } = useTenantScope();
  const allowed = authenticated && role !== 'driver';
  const key = tenantKey({ userId, companyId }, 'notifications');
  const notices = useQuery({ queryKey: key, enabled: allowed, queryFn: () => saasApi.notices(api) });
  // Marking read is only a convenience: a failure leaves the notice unread for next time.
  const mark = (path: string) => void api.request({ method: 'POST', path }).then(() => client.invalidateQueries({ queryKey: key })).catch(() => undefined);
  const title = (type: string) => {
    const known = TYPES.find((item) => item === type);
    return known ? t(`saas.notice.${known}`) : t('saas.notifications');
  };
  const openNotice = (notice: Notice) => {
    if (!notice.read) mark(`/notifications/${notice.id}/read`);
    router.push(notice.type === 'support_reply' ? '/(app)/support' : '/subscription');
  };

  return (
    <AppScreen scroll header={{ title: t('saas.notifications'), icon: 'notifications' }}>
      {!allowed ? <PermissionDeniedState /> : null}
      {allowed && notices.isLoading ? <SkeletonLoader rows={3} /> : null}
      {allowed && notices.isError ? <ErrorState onRetry={() => void notices.refetch()} /> : null}
      {!notices.isError && notices.data?.notifications.length === 0 ? <EmptyState icon="notifications" title={t('saas.noNoticesTitle')} body={t('saas.noNoticesBody')} /> : null}
      {notices.data?.unread_count ? <AppButton label={t('saas.markAll')} variant="secondary" onPress={() => mark('/notifications/read-all')} /> : null}
      {notices.data?.notifications.length ? (
        <ListGroup>
          {notices.data.notifications.map((notice) => (
            <ListItem
              key={notice.id}
              icon={notice.type === 'support_reply' ? 'support' : (TYPES as readonly string[]).includes(notice.type) ? 'subscription' : 'notifications'}
              title={title(notice.type)}
              // Other notices carry internal event names after the company name.
              subtitle={notice.type === 'support_reply' ? notice.body : notice.body.split(' · ')[0]}
              detail={formatBusinessDate(notice.created_at, locale)}
              right={notice.read ? undefined : <StatusBadge label={t('saas.unread')} tone="warning" />}
              onPress={() => openNotice(notice)}
            />
          ))}
        </ListGroup>
      ) : null}
      <InfoNote text={t('saas.inAppOnly')} />
    </AppScreen>
  );
}
