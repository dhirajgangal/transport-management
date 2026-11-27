import { useState } from 'react';
import { Pressable, RefreshControl, ScrollView, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import Svg, { Defs, LinearGradient, Rect, Stop } from 'react-native-svg';

import { getSubscriptionCurrent } from '@/api/auth';
import { api } from '@/api/runtime';
import { loadObject } from '@/features/accounting/accountingApi';
import { canReadAccounting, reportOutstanding } from '@/features/accounting/contract';
import { readPageMeta } from '@/features/masters/contract';
import { textOf } from '@/features/operations/contract';
import { loadRecentTrips } from '@/features/operations/operationsApi';
import { AppText } from '@/components/AppText';
import { KitIcon, type KitIconName } from '@/components/KitIcon';
import { modulesForRole, type ModuleLink } from '@/navigation/shell';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useSessionStore } from '@/stores/sessionStore';
import { useTheme } from '@/theme/ThemeProvider';
import { radius } from '@/theme/tokens';
import { formatInr } from '@/utils/money';

export function OwnerDashboard() {
  const { t } = useTranslation();
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const { colors } = useTheme();
  const locale = usePreferenceStore((state) => state.locale);
  const user = useSessionStore((state) => state.user);
  const active = useSessionStore((state) => state.active);
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const owner = role === 'owner';
  const modules = modulesForRole(role);
  const month = new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : locale === 'gu' ? 'gu-IN' : 'en-IN', {
    month: 'long',
    year: 'numeric',
    timeZone: 'Asia/Kolkata',
  }).format(new Date());
  const subscription = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'subscription-current'),
    enabled: authenticated && owner && permissions.includes('subscription.read'),
    queryFn: async () => (await getSubscriptionCurrent(api)).data.subscription,
    retry: false,
  });
  const vehicles = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'dashboard-vehicle-count'),
    enabled: authenticated && owner,
    queryFn: async ({ signal }) => {
      const response = await api.request<Record<string, unknown>>({ method: 'GET', path: '/vehicles?per_page=1', signal });
      return readPageMeta(response.meta).total;
    },
    retry: false,
  });
  const operations = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'dashboard-operations'),
    enabled: authenticated && owner,
    queryFn: async ({ signal }) => {
      const response = await api.request<{ operations: { active_trips?: number } }>({ method: 'GET', path: '/dashboard/operations', signal });
      return response.data.operations.active_trips;
    },
    retry: false,
  });
  const recent = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'dashboard-recent-trips', role),
    enabled: authenticated,
    queryFn: ({ signal }) => loadRecentTrips(role, signal),
    retry: false,
  });
  const receivables = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'dashboard-receivables'),
    enabled: authenticated && owner && canReadAccounting(permissions),
    queryFn: async ({ signal }) => {
      const data = await loadObject('/accounting/reports/receivables', signal);
      const report = data.receivables_report;
      return reportOutstanding(report && typeof report === 'object' ? report as Record<string, unknown> : null);
    },
    retry: false,
  });
  const refreshing = vehicles.isRefetching || operations.isRefetching || subscription.isRefetching || recent.isRefetching || receivables.isRefetching;

  return (
    <ScrollView
      style={{ flex: 1, backgroundColor: colors.background }}
      refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => { void vehicles.refetch(); void operations.refetch(); void subscription.refetch(); void recent.refetch(); void receivables.refetch(); }} tintColor={colors.primary} />}
      contentContainerStyle={{ paddingBottom: 28 + insets.bottom, gap: 16 }}
    >
      <View
        style={{
          backgroundColor: colors.card,
          borderBottomWidth: 1,
          borderBottomColor: colors.line,
          paddingHorizontal: 18,
          paddingTop: 8,
          paddingBottom: 16,
          flexDirection: 'row',
          alignItems: 'center',
          gap: 12,
        }}
      >
        <IconTile name="truck" />
        <View style={{ flex: 1, minWidth: 0, gap: 2 }}>
          <AppText weight="bold" numberOfLines={1} style={{ fontSize: 22 }}>
            {t('home.greeting', { name: user?.name ?? '' })}
          </AppText>
          <AppText muted numberOfLines={1}>
            {active?.company.name} • {month}
          </AppText>
        </View>
        {role === 'driver' ? (
          <View style={{ width: 48 }} />
        ) : (
          <Pressable accessibilityRole="button" accessibilityLabel={t('modules.vehicles')} onPress={() => router.push('/(app)/vehicles')}>
            <IconTile name="truck" />
          </Pressable>
        )}
      </View>

      <View style={{ paddingHorizontal: 18, gap: 16 }}>
        {owner ? <IncomeCard /> : null}
        {owner ? (
          <View style={{ gap: 12 }}>
            <View style={{ flexDirection: 'row', gap: 12 }}>
              <StatTile label={t('dashboard.totalVehicles')} value={countText(vehicles.data, vehicles.isError || vehicles.isLoading, t('dashboard.unavailableValue'))} />
              <StatTile label={t('dashboard.runningTrips')} value={countText(operations.data, operations.isError || operations.isLoading, t('dashboard.unavailableValue'))} />
            </View>
            <View style={{ flexDirection: 'row', gap: 12 }}>
              <StatTile label={t('dashboard.preliminary')} note={t('dashboard.notFinal')} value={t('dashboard.unavailableValue')} />
              <StatTile label={t('dashboard.outstanding')} note={t('accounts.recognisedOnly')} value={receivables.isError || receivables.isLoading ? t('dashboard.unavailableValue') : formatInr(receivables.data ?? null)} />
            </View>
          </View>
        ) : null}

        <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
          <AppText weight="bold" style={{ fontSize: 18 }}>
            {t('dashboard.modules')}
          </AppText>
        </View>
        <View style={{ flexDirection: 'row', flexWrap: 'wrap' }}>
          {modules.map((item) => (
            <ModuleTile key={item.id} item={item} onPress={() => router.push(item.href)} />
          ))}
        </View>

        <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
          <AppText weight="bold" style={{ fontSize: 18 }}>
            {t('dashboard.today')}
          </AppText>
          <Pressable accessibilityRole="button" onPress={() => router.push('/(app)/trips')}>
            <AppText weight="semibold" style={{ color: colors.primary }}>
              {t('dashboard.seeAll')}
            </AppText>
          </Pressable>
        </View>
        {(recent.data?.items.length ?? 0) === 0 ? (
          <View
            style={{
              backgroundColor: colors.card,
              borderRadius: radius.card,
              borderWidth: 1,
              borderColor: colors.line,
              padding: 16,
              flexDirection: 'row',
              gap: 12,
              alignItems: 'center',
            }}
          >
            <IconTile name="trip" />
            <AppText muted style={{ flex: 1 }}>
              {recent.isLoading || recent.isError ? t('dashboard.figureUnavailable') : t('dashboard.noWork')}
            </AppText>
          </View>
        ) : recent.data?.items.map((item) => (
          <Pressable
            key={String(item.id)}
            accessibilityRole="button"
            onPress={() => router.push(`/(app)/trips/${String(item.id)}`)}
            style={{
              backgroundColor: colors.card,
              borderRadius: radius.card,
              borderWidth: 1,
              borderColor: colors.line,
              padding: 16,
              flexDirection: 'row',
              gap: 12,
              alignItems: 'center',
            }}
          >
            <IconTile name="trip" />
            <View style={{ flex: 1, gap: 2 }}>
              <AppText weight="semibold">{textOf(item, 'trip_number') || `#${String(item.id)}`}</AppText>
              <AppText muted>{textOf(item, 'status')}</AppText>
            </View>
          </Pressable>
        ))}

        {owner ? (
          <Pressable accessibilityRole="button" onPress={() => router.push('/subscription')}>
            <View style={{ backgroundColor: colors.soft, borderRadius: radius.input, padding: 14, flexDirection: 'row', gap: 10, alignItems: 'center' }}>
              <KitIcon name="subscription" size={18} color={colors.primary} />
              <AppText style={{ flex: 1 }}>
                {t('dashboard.plan')}
                {' • '}
                {subscription.data?.status ?? t('dashboard.figureUnavailable')}
              </AppText>
            </View>
          </Pressable>
        ) : null}
        <AppText muted style={{ textAlign: 'center', fontSize: 11 }}>
          {t('dashboard.footer')}
        </AppText>
      </View>
    </ScrollView>
  );
}

function countText(value: number | null | undefined, unavailable: boolean, fallback: string): string {
  if (unavailable || value === null || value === undefined) {
    return fallback;
  }
  return String(value);
}

function IncomeCard() {
  const { t } = useTranslation();
  const [width, setWidth] = useState(0);
  return (
    <View onLayout={(event) => setWidth(event.nativeEvent.layout.width)} style={{ height: 168, borderRadius: 22, overflow: 'hidden' }}>
      {width > 0 ? (
        <Svg style={{ position: 'absolute', left: 0, top: 0 }} width={width} height={168}>
          <Defs>
            <LinearGradient id="income" x1="0" y1="0" x2="1" y2="1">
              <Stop offset="0" stopColor="#1264E8" />
              <Stop offset="1" stopColor="#38BDF8" />
            </LinearGradient>
          </Defs>
          <Rect width={width} height={168} rx={22} fill="url(#income)" />
        </Svg>
      ) : null}
      <View style={{ flex: 1, padding: 18, justifyContent: 'space-between' }}>
        <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start', gap: 12 }}>
          <AppText style={{ color: '#F0F6FF', flex: 1 }}>{t('dashboard.recognisedIncome')}</AppText>
          <View style={{ width: 36, height: 36, borderRadius: 12, backgroundColor: 'rgba(255,255,255,0.18)', alignItems: 'center', justifyContent: 'center' }}>
            <KitIcon name="analytics" size={18} color="#FFFFFF" />
          </View>
        </View>
        <AppText weight="bold" style={{ color: '#FFFFFF', fontSize: 32 }}>
          {t('dashboard.unavailableValue')}
        </AppText>
        <AppText style={{ color: '#E5EFFC' }}>{t('dashboard.figureUnavailable')}</AppText>
      </View>
    </View>
  );
}

function StatTile({ label, note, value }: { label: string; note?: string; value: string }) {
  const { colors } = useTheme();
  return (
    <View
      style={{
        flex: 1,
        backgroundColor: colors.card,
        borderRadius: radius.card,
        borderWidth: 1,
        borderColor: colors.line,
        padding: 14,
        gap: 6,
        minHeight: 92,
      }}
    >
      <AppText muted>{label}</AppText>
      <AppText weight="bold" style={{ fontSize: 22 }}>
        {value}
      </AppText>
      {note ? <AppText muted style={{ fontSize: 12 }}>{note}</AppText> : null}
    </View>
  );
}

function ModuleTile({ item, onPress }: { item: ModuleLink; onPress: () => void }) {
  const { t } = useTranslation();
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={t(`modules.${item.id}`)}
      onPress={onPress}
      style={{ width: '25%', alignItems: 'center', gap: 8, paddingVertical: 8, minHeight: 88 }}
    >
      <IconTile name={item.icon} />
      <AppText style={{ textAlign: 'center', fontSize: 12 }}>{t(`modules.${item.id}`)}</AppText>
    </Pressable>
  );
}

function IconTile({ name }: { name: KitIconName }) {
  const { colors } = useTheme();
  return (
    <View
      style={{
        width: 48,
        height: 48,
        borderRadius: 16,
        backgroundColor: colors.soft,
        alignItems: 'center',
        justifyContent: 'center',
      }}
    >
      <KitIcon name={name} size={22} color={colors.primary} />
    </View>
  );
}
