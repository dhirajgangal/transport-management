import { useEffect, useState } from 'react';
import { FlatList, RefreshControl, View } from 'react-native';
import { type Href, useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useInfiniteQuery } from '@tanstack/react-query';

import { InfoNote } from '@/components/InfoNote';
import { useFeatures } from '@/features/subscription/useFeatures';
import { masterScene } from '@/features/masters/scene';
import type { ClassifiedError } from '@/api/errors';
import { AppButton } from '@/components/AppButton';
import { AppScreen } from '@/components/AppScreen';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { FilterBar } from '@/components/FilterBar';
import { NoResultsState } from '@/components/NoResultsState';
import { GroupedRow, ListItem } from '@/components/ListItem';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SearchField } from '@/components/SearchField';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { StatusBadge } from '@/components/StatusBadge';
import type { MasterDefinition } from '@/features/masters/catalog';
import { canManageMasters, roleMayOpenMaster } from '@/features/masters/contract';
import { loadMasterPage } from '@/features/masters/masterApi';
import { statusTone, valueLabel } from '@/features/shared/labels';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useRefreshColors } from '@/theme/useRefreshColors';
import { layout, space } from '@/theme/tokens';
import { categoryName } from '@/features/shared/categoryName';

export function MasterList({
  definition,
  detailHref,
  createHref,
}: {
  definition: MasterDefinition;
  detailHref: (id: number) => string;
  createHref: string;
}) {
  const { t } = useTranslation();
  const refreshColors = useRefreshColors();
  const router = useRouter();
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const [draft, setDraft] = useState('');
  const [search, setSearch] = useState('');
  const [filter, setFilter] = useState('');
  const allowed = authenticated && roleMayOpenMaster(role, definition.kind);
  const manage = canManageMasters(role, permissions);
  const features = useFeatures();
  // Vehicles is a tab, so it has nowhere to go back to.
  const root = definition.kind === 'vehicles';
  const header = {
    title: t(definition.titleKey),
    subtitle: t(definition.subtitleKey),
    back: !root,
    fallback: (['vehicle-types', 'vehicle-groups', 'expense-categories', 'locations', 'routes', 'materials'].includes(definition.kind) ? '/(app)/masters' : '/(app)/home') as Href,
    icon: definition.icon,
  };

  useEffect(() => {
    const timer = setTimeout(() => setSearch(draft), 300);
    return () => clearTimeout(timer);
  }, [draft]);

  const list = useInfiniteQuery({
    queryKey: tenantKey({ userId, companyId }, 'masters', definition.kind, search, filter),
    enabled: allowed,
    initialPageParam: 1,
    queryFn: ({ pageParam, signal }) => loadMasterPage(definition, { page: pageParam, search, filter, role }, signal),
    getNextPageParam: (last) => (last.page < last.lastPage ? last.page + 1 : undefined),
    retry: false,
  });

  if (!allowed) {
    return (
      <AppScreen header={header}>
        <PermissionDeniedState onBack={() => router.back()} />
      </AppScreen>
    );
  }

  const items = list.data?.pages.flatMap((page) => page.items) ?? [];
  const error = list.error as ClassifiedError | null;
  const openNew = () => router.push(createHref as Href);
  const filtering = draft !== '' || filter !== '';

  const edges = root ? (['top'] as const) : (['top', 'bottom'] as const);
  return (
    <AppScreen
      header={header}
      edges={[...edges]}
      padded={false}
      footer={!manage ? undefined : features.allows(String(createHref)) ? <AppButton label={t(definition.addKey)} trailing="›" onPress={openNew} /> : <InfoNote text={t('subscription.featureOff')} />}
    >
      <FlatList
        data={items}
        keyExtractor={(item) => String(item.id)}
        refreshControl={<RefreshControl {...refreshColors} refreshing={list.isRefetching && !list.isFetchingNextPage} onRefresh={() => void list.refetch()} />}
        contentContainerStyle={{ padding: layout.screenPadding }}
        keyboardShouldPersistTaps="handled"
        // A stable element: a new component type here would drop the search field's focus.
        ListHeaderComponent={
          <View style={{ gap: layout.stackGap, paddingBottom: layout.stackGap }}>
            {definition.searchable === false ? null : (
              <SearchField
                label={t('masters.search')}
                value={draft}
                onChange={setDraft}
                clear={filtering ? { label: t('masters.clearFilters'), onPress: () => { setDraft(''); setSearch(''); setFilter(''); } } : undefined}
              />
            )}
            {definition.filters.length > 0 ? <FilterBar value={filter} onChange={setFilter} options={definition.filters.filter((item) => item.value !== 'archived' || canManageMasters(role, permissions)).map((item) => ({ id: item.value, label: t(item.labelKey) }))} /> : null}
            {list.isLoading ? <SkeletonLoader /> : null}
            {error?.kind === 'forbidden' ? <PermissionDeniedState onBack={() => router.back()} /> : null}
            {error && error.kind !== 'forbidden' && error.kind !== 'cancelled' ? <ErrorState onRetry={() => void list.refetch()} /> : null}
            {list.isSuccess && items.length === 0 ? (
              filtering ? (
                <NoResultsState body={t('masters.emptyBody')} onClear={() => { setDraft(''); setSearch(''); setFilter(''); }} />
              ) : (
                <EmptyState scene={masterScene(definition.kind, definition.icon)} icon={definition.icon} title={t('masters.emptyTitle')} body={t('ops.emptyBody')} />
              )
            ) : null}
          </View>
        }
        renderItem={({ item, index }) => {
          const status = item[definition.statusField];
          const statusText = typeof status === 'string' ? status : '';
          const raw = definition.subtitle(item);
          // Partner type and category class are codes; other subtitles are names the user typed.
          const subtitle = definition.kind === 'partners' || definition.kind === 'expense-categories' ? valueLabel(t, raw) : raw;
          return (
            <GroupedRow index={index} count={items.length}>
              <ListItem
                icon={definition.icon}
                title={(definition.kind === 'expense-categories' ? categoryName(t, definition.title(item)) : definition.title(item)) || t('masters.notLoaded')}
                subtitle={subtitle || undefined}
                right={statusText ? <StatusBadge label={valueLabel(t, statusText)} tone={statusTone(statusText)} /> : undefined}
                onPress={() => router.push(detailHref(Number(item.id)) as Href)}
              />
            </GroupedRow>
          );
        }}
        onEndReached={() => {
          if (list.hasNextPage && !list.isFetchingNextPage) {
            void list.fetchNextPage();
          }
        }}
        ListFooterComponent={list.hasNextPage ? (
          <View style={{ paddingTop: space.md }}>
            <AppButton label={t('masters.loadMore')} variant="secondary" loading={list.isFetchingNextPage} onPress={() => void list.fetchNextPage()} />
          </View>
        ) : undefined}
      />
    </AppScreen>
  );
}
