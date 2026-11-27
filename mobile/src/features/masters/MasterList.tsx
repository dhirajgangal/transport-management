import { useEffect, useState } from 'react';
import { FlatList, Pressable, RefreshControl, TextInput, View } from 'react-native';
import { type Href, useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useInfiniteQuery } from '@tanstack/react-query';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import type { ClassifiedError } from '@/api/errors';
import { AppText } from '@/components/AppText';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { KitIcon } from '@/components/KitIcon';
import { LoadingState } from '@/components/LoadingState';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { StatusBadge } from '@/components/StatusBadge';
import type { MasterDefinition } from '@/features/masters/catalog';
import { canManageMasters, roleMayOpenMaster } from '@/features/masters/contract';
import { loadMasterPage } from '@/features/masters/masterApi';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useTheme } from '@/theme/ThemeProvider';
import { radius, touchTarget } from '@/theme/tokens';

const statusLabel: Record<string, string> = {
  active: 'masters.active',
  inactive: 'masters.inactive',
  on_leave: 'masters.onLeave',
  archived: 'masters.archive',
  terminated: 'masters.ended',
  individual: 'masters.individual',
  organization: 'masters.organization',
  joint: 'masters.joint',
};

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
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const { colors } = useTheme();
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const [draft, setDraft] = useState('');
  const [search, setSearch] = useState('');
  const [filter, setFilter] = useState('');
  const allowed = authenticated && roleMayOpenMaster(role, definition.kind);
  const manage = canManageMasters(role, permissions);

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
      <View style={{ flex: 1, backgroundColor: colors.background, padding: 18, paddingTop: insets.top + 12 }}>
        <PermissionDeniedState onBack={() => router.back()} />
      </View>
    );
  }

  const items = list.data?.pages.flatMap((page) => page.items) ?? [];
  const error = list.error as ClassifiedError | null;

  return (
    <View style={{ flex: 1, backgroundColor: colors.background }}>
      <FlatList
        data={items}
        keyExtractor={(item) => String(item.id)}
        refreshControl={<RefreshControl refreshing={list.isRefetching && !list.isFetchingNextPage} onRefresh={() => void list.refetch()} tintColor={colors.primary} />}
        contentContainerStyle={{ paddingBottom: 16, gap: 12 }}
        ListHeaderComponent={
          <View>
            <View style={{ backgroundColor: colors.card, paddingTop: insets.top + 8, paddingHorizontal: 18, paddingBottom: 16, flexDirection: 'row', alignItems: 'center', gap: 12, borderBottomWidth: 1, borderBottomColor: colors.line }}>
              <Pressable accessibilityRole="button" accessibilityLabel={t('common.back')} onPress={() => (router.canGoBack() ? router.back() : router.replace('/(app)/home'))} style={tileStyle(colors.soft)}>
                <AppText weight="bold" style={{ color: colors.primary, fontSize: 20 }}>{'‹'}</AppText>
              </Pressable>
              <View style={{ flex: 1, minWidth: 0 }}>
                <AppText weight="bold" numberOfLines={1} style={{ fontSize: 22 }}>{t(definition.titleKey)}</AppText>
                <AppText muted numberOfLines={1}>{t(definition.subtitleKey)}</AppText>
              </View>
              <View style={tileStyle(colors.soft)}>
                <KitIcon name={definition.icon} size={22} color={colors.primary} />
              </View>
            </View>
            <View style={{ paddingHorizontal: 18, paddingTop: 16, gap: 12 }}>
              <View style={{ minHeight: touchTarget, borderRadius: radius.input, backgroundColor: colors.card, borderWidth: 1, borderColor: colors.line, flexDirection: 'row', alignItems: 'center', paddingHorizontal: 12, gap: 8 }}>
                <KitIcon name="search" size={18} color={colors.muted} />
                <TextInput
                  accessibilityLabel={t('masters.search')}
                  value={draft}
                  onChangeText={setDraft}
                  placeholder={t('masters.search')}
                  placeholderTextColor={colors.muted}
                  style={{ flex: 1, color: colors.text, fontSize: 16, minHeight: touchTarget }}
                />
                <Pressable accessibilityRole="button" accessibilityLabel={t('masters.clearFilters')} onPress={() => { setDraft(''); setSearch(''); setFilter(''); }}>
                  <KitIcon name="filter" size={18} color={colors.primary} />
                </Pressable>
              </View>
              <View style={{ flexDirection: 'row', gap: 8 }}>
                {definition.filters.map((item) => {
                  const selected = filter === item.value;
                  return (
                    <Pressable key={item.labelKey + item.value} accessibilityRole="button" onPress={() => setFilter(item.value)} style={{ minHeight: touchTarget, paddingHorizontal: 16, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: selected ? colors.primary : colors.soft }}>
                      <AppText weight="semibold" style={{ color: selected ? '#FFFFFF' : colors.muted }}>{t(item.labelKey)}</AppText>
                    </Pressable>
                  );
                })}
              </View>
            </View>
          </View>
        }
        ListEmptyComponent={
          <View style={{ paddingHorizontal: 18 }}>
            {list.isLoading ? <LoadingState /> : null}
            {error?.kind === 'forbidden' ? <PermissionDeniedState onBack={() => router.back()} /> : null}
            {error && error.kind !== 'forbidden' && error.kind !== 'cancelled' ? <ErrorState onRetry={() => void list.refetch()} /> : null}
            {list.isSuccess && items.length === 0 ? <EmptyState title={t('masters.emptyTitle')} body={t('masters.emptyBody')} /> : null}
          </View>
        }
        renderItem={({ item, index }) => {
          const status = item[definition.statusField];
          const statusText = typeof status === 'string' ? status : '';
          const subtitle = definition.kind === 'partners' && statusLabel[definition.subtitle(item)]
            ? t(statusLabel[definition.subtitle(item)] ?? 'masters.notLoaded')
            : definition.subtitle(item);
          return (
            <Pressable
              accessibilityRole="button"
              onPress={() => router.push(detailHref(Number(item.id)) as Href)}
              style={{ marginHorizontal: 18, backgroundColor: colors.card, borderTopLeftRadius: index === 0 ? radius.card : 0, borderTopRightRadius: index === 0 ? radius.card : 0, borderBottomLeftRadius: index === items.length - 1 ? radius.card : 0, borderBottomRightRadius: index === items.length - 1 ? radius.card : 0, borderWidth: 1, borderColor: colors.line, borderTopWidth: index === 0 ? 1 : 0, padding: 14, flexDirection: 'row', alignItems: 'center', gap: 12 }}
            >
              <View style={tileStyle(colors.soft)}>
                <KitIcon name={definition.icon} size={20} color={colors.primary} />
              </View>
              <View style={{ flex: 1, minWidth: 0, gap: 2 }}>
                <AppText weight="semibold" numberOfLines={1}>{definition.title(item) || t('masters.notLoaded')}</AppText>
                {subtitle ? <AppText muted numberOfLines={1}>{subtitle}</AppText> : null}
              </View>
              {statusText ? <StatusBadge label={t(statusLabel[statusText] ?? 'masters.notLoaded')} tone={statusText === 'active' ? 'success' : statusText === 'inactive' ? 'warning' : 'neutral'} /> : null}
            </Pressable>
          );
        }}
        onEndReached={() => {
          if (list.hasNextPage && !list.isFetchingNextPage) {
            void list.fetchNextPage();
          }
        }}
        ListFooterComponent={list.hasNextPage ? (
          <Pressable accessibilityRole="button" onPress={() => void list.fetchNextPage()} style={{ minHeight: touchTarget, alignItems: 'center', justifyContent: 'center' }}>
            <AppText weight="semibold" style={{ color: colors.primary }}>{t('masters.loadMore')}</AppText>
          </Pressable>
        ) : undefined}
      />
      {manage ? (
        <View style={{ paddingHorizontal: 18, paddingBottom: Math.max(insets.bottom, 12) }}>
          <Pressable accessibilityRole="button" onPress={() => router.push(createHref as Href)} style={{ minHeight: touchTarget, borderRadius: radius.button, backgroundColor: colors.primary, alignItems: 'center', justifyContent: 'center', flexDirection: 'row', gap: 8 }}>
            <AppText weight="semibold" style={{ color: '#FFFFFF', fontSize: 16 }}>{t(definition.addKey)}</AppText>
            <AppText weight="semibold" style={{ color: '#FFFFFF' }}>{'›'}</AppText>
          </Pressable>
        </View>
      ) : null}
    </View>
  );
}

function tileStyle(backgroundColor: string) {
  return { width: 48, height: 48, borderRadius: 16, backgroundColor, alignItems: 'center' as const, justifyContent: 'center' as const };
}
