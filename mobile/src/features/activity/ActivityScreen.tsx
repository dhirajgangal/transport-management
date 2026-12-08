import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useInfiniteQuery } from '@tanstack/react-query';

import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { ListGroup, ListItem } from '@/components/ListItem';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { activityLines, type ActivityRow } from '@/features/activity/describe';

type Page = { rows: ActivityRow[]; page: number; last: number };

/** The company's activity, or one record's history when opened from it. Owners only; the server decides. */
export function ActivityScreen({ subject, id }: { subject?: string; id?: string }) {
  const { t } = useTranslation();
  const router = useRouter();
  const locale = usePreferenceStore((state) => state.locale);
  const { userId, companyId, permissions, authenticated } = useTenantScope();
  const allowed = authenticated && permissions.includes('company.activity.read');
  const record = subject && id ? `&subject=${subject}&subject_id=${Number(id)}` : '';
  const feed = useInfiniteQuery({
    queryKey: tenantKey({ userId, companyId }, 'activity', record),
    enabled: allowed,
    initialPageParam: 1,
    queryFn: async ({ pageParam, signal }): Promise<Page> => {
      const response = await api.request<{ activity: ActivityRow[] }>({ method: 'GET', path: `/activity?page=${pageParam}${record}`, signal });
      const meta = (response.meta ?? {}) as { last_page?: number };
      return { rows: response.data.activity, page: pageParam, last: meta.last_page ?? pageParam };
    },
    getNextPageParam: (last) => (last.page < last.last ? last.page + 1 : undefined),
    retry: false,
  });
  const header = { title: t(record ? 'activity.history' : 'activity.title'), subtitle: t('activity.subtitle'), fallback: '/(app)/more' as const, icon: 'document' as const };
  if (!allowed) {
    return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  }
  const rows = feed.data?.pages.flatMap((page) => page.rows) ?? [];
  const time = new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : locale === 'gu' ? 'gu-IN' : 'en-IN', {
    day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit', timeZone: 'Asia/Kolkata',
  });
  return (
    <AppScreen scroll header={header}>
      {feed.isLoading ? <SkeletonLoader rows={4} /> : null}
      {feed.isError ? <ErrorState onRetry={() => { void feed.refetch(); }} /> : null}
      {feed.isSuccess && rows.length === 0 ? <EmptyState plain icon="document" title={t('activity.empty')} body={t('activity.emptyBody')} /> : null}
      {rows.length > 0 ? (
        <ListGroup>
          {rows.map((row) => {
            const lines = activityLines(t, row);
            return (
              <ListItem
                key={row.id}
                icon="document"
                title={lines.title}
                subtitle={[`${row.actor?.name ?? t('activity.system')} · ${row.at ? time.format(new Date(row.at)) : ''}`, ...lines.details].join('\n')}
              />
            );
          })}
        </ListGroup>
      ) : null}
      {feed.hasNextPage ? <AppButton label={t('activity.more')} variant="secondary" loading={feed.isFetchingNextPage} onPress={() => { void feed.fetchNextPage(); }} /> : null}
      {rows.length > 0 ? <AppText variant="caption" muted>{t('activity.note')}</AppText> : null}
    </AppScreen>
  );
}
