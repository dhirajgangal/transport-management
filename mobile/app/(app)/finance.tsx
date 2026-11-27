import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { AppScreen } from '@/components/AppScreen';
import { EmptyState } from '@/components/EmptyState';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { canAccessArea } from '@/navigation/roles';
import { useSessionStore } from '@/stores/sessionStore';

export default function FinanceRoute() {
  const { t } = useTranslation();
  const router = useRouter();
  const role = useSessionStore((state) => state.active?.role ?? '');
  if (!canAccessArea(role, 'owner')) {
    return (
      <AppScreen edges={['top']}>
        <PermissionDeniedState onBack={() => router.back()} />
      </AppScreen>
    );
  }
  return (
    <AppScreen edges={['top']}>
      <EmptyState title={t('home.unavailableTitle')} body={t('home.unavailableBody')} />
    </AppScreen>
  );
}
