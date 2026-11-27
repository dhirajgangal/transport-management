import { useRouter } from 'expo-router';

import { AppScreen } from '@/components/AppScreen';
import { ErrorState } from '@/components/ErrorState';
import { useSessionStore } from '@/stores/sessionStore';

export default function ErrorRoute() {
  const router = useRouter();
  const restore = useSessionStore((state) => state.restore);
  return (
    <AppScreen>
      <ErrorState
        onRetry={() => {
          void restore().then(() => router.replace('/'));
        }}
      />
    </AppScreen>
  );
}
