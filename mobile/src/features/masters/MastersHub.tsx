import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { AppScreen } from '@/components/AppScreen';
import { type KitIconName } from '@/components/KitIcon';
import { ListGroup, ListItem } from '@/components/ListItem';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { roleMayOpenMaster } from '@/features/masters/contract';
import { useTenantScope } from '@/session/useTenantScope';

const entries = [
  { kind: 'vehicle-groups', icon: 'vehicles', title: 'masters.groupsTitle', subtitle: 'masters.groupsSubtitle' },
  { kind: 'expense-categories', icon: 'expense', title: 'masters.categoriesTitle', subtitle: 'masters.categoriesSubtitle' },
  { kind: 'vehicle-types', icon: 'vehicles', title: 'masters.typesTitle', subtitle: 'masters.typesSubtitle' },
  { kind: 'locations', icon: 'map', title: 'masters.locationsTitle', subtitle: 'masters.locationsSubtitle' },
  { kind: 'routes', icon: 'route', title: 'masters.routesTitle', subtitle: 'masters.routesSubtitle' },
  { kind: 'materials', icon: 'trailer', title: 'masters.materialsTitle', subtitle: 'masters.materialsSubtitle' },
] as const satisfies readonly { kind: string; icon: KitIconName; title: string; subtitle: string }[];

export function MastersHub() {
  const { t } = useTranslation();
  const router = useRouter();
  const { role, authenticated } = useTenantScope();
  const allowed = entries.filter((entry) => authenticated && roleMayOpenMaster(role, entry.kind));
  return (
    <AppScreen art="vehicles" scroll header={{ title: t('more.masters'), subtitle: t('more.mastersSubtitle'), fallback: '/(app)/more', icon: 'dashboard' }}>
      {allowed.length === 0 ? (
        <PermissionDeniedState />
      ) : (
        <ListGroup>
          {allowed.map((entry) => (
            <ListItem
              key={entry.kind}
              icon={entry.icon}
              title={t(entry.title)}
              subtitle={t(entry.subtitle)}
              onPress={() => router.push(`/(app)/masters/${entry.kind}`)}
            />
          ))}
        </ListGroup>
      )}
    </AppScreen>
  );
}
