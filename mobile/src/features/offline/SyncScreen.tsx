import { View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { useFeatures } from '@/features/subscription/useFeatures';
import { AppButton } from '@/components/AppButton';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { EmptyState } from '@/components/EmptyState';
import { FinancialSummaryCard } from '@/components/FinancialSummaryCard';
import { InfoNote } from '@/components/InfoNote';
import { ListGroup, ListItem } from '@/components/ListItem';
import { StateCard } from '@/components/StateCard';
import { StatusBadge } from '@/components/StatusBadge';
import { entryIcon, entrySummary, entryTitle, entryTone, featureHeld } from '@/features/offline/entryPresentation';
import { offlineActions } from '@/features/offline/offlineActions';
import { useTenantScope } from '@/session/useTenantScope';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { useSyncStore } from '@/sync/syncStore';
import { useTheme } from '@/theme/ThemeProvider';
import { space } from '@/theme/tokens';

export function SyncScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const { colors } = useTheme();
  const { permissions } = useTenantScope();
  const online = useConnectivityStore((state) => state.online);
  const { available, queue, bootstrap, syncing, error, sync } = useSyncStore();
  const features = useFeatures();
  const header = { title: t('sync.title'), subtitle: t('sync.subtitle'), icon: 'sync' as const, fallback: '/(app)/home' as const };

  if (available === false) {
    return (
      <AppScreen scroll header={header}>
        <StateCard icon="lock" title={t('sync.unavailableTitle')} body={t('offline.encryptionBlocked')} />
      </AppScreen>
    );
  }

  const waiting = queue.filter((row) => row.state !== 'applied');
  const permitted = offlineActions(permissions);
  const actions = permitted.filter((action) => features.allows(`/sync/new?type=${action}`));
  return (
    <AppScreen
      scroll
      header={header}
      footer={<AppButton label={t('sync.now')} trailing="›" loading={syncing} disabled={!online} onPress={() => { void sync(); }} />}
    >
      <FinancialSummaryCard
        artwork={false}
        label={t('sync.waiting')}
        value={String(waiting.length)}
        note={online ? t('sync.online') : t('sync.noNetwork')}
      />
      {error ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{error}</AppText> : null}
      {queue.length === 0 ? (
        <EmptyState scene="sync" icon="sync" title={t('sync.emptyTitle')} body={t('sync.emptyBody')} />
      ) : (
        <ListGroup>
          {[...waiting, ...queue.filter((row) => row.state === 'applied').reverse()].map((row) => (
            <ListItem
              key={row.operation_uuid}
              icon={entryIcon(row)}
              title={entryTitle(t, row)}
              subtitle={[entrySummary(t, row, bootstrap?.trips), featureHeld(row) ? t('sync.why.feature') : ''].filter(Boolean).join(' · ')}
              right={<StatusBadge label={t(`sync.state.${row.state}`)} tone={entryTone(row)} />}
              onPress={row.state === 'applied' ? undefined : () => router.push(`/(app)/sync/${row.operation_uuid}`)}
            />
          ))}
        </ListGroup>
      )}
      {actions.length > 0 ? (
        <View style={{ gap: space.sm }}>
          <AppText variant="title" accessibilityRole="header">{t('sync.record')}</AppText>
          {bootstrap ? (
            <ListGroup>
              {actions.map((action) => (
                <ListItem
                  key={action}
                  icon={action === 'newTrip' || action === 'load' ? 'route' : action === 'diesel' ? 'diesel' : action === 'expense' ? 'expense' : action === 'odometer' ? 'vehicles' : 'route'}
                  title={t(`sync.action.${action}`)}
                  onPress={() => router.push(`/(app)/sync/new?type=${action}`)}
                />
              ))}
            </ListGroup>
          ) : (
            <InfoNote text={t('sync.needOnceOnline')} />
          )}
        </View>
      ) : null}
      {actions.length < permitted.length ? <InfoNote text={t('subscription.featureOff')} /> : null}
      <InfoNote text={t('sync.safety')} />
    </AppScreen>
  );
}
