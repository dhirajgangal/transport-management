import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppScreen } from '@/components/AppScreen';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { useSessionStore } from '@/stores/sessionStore';

export default function DeniedRoute() {
  const { t } = useTranslation();
  const router = useRouter();
  const active = useSessionStore((state) => state.active);
  const partner = active !== null && active.role !== 'owner' && active.role !== 'office_staff' && active.role !== 'driver';
  return (
    <AppScreen>
      <PermissionDeniedState partner={partner} onBack={() => router.back()} />
      {active === null ? <AppButton label={t('team.invitations')} variant="secondary" onPress={() => router.push('/invitations')} /> : null}
    </AppScreen>
  );
}
