import { AppScreen } from '@/components/AppScreen';
import { SubscriptionBlockedState } from '@/components/SubscriptionBlockedState';

export default function SubscriptionRestrictedRoute() {
  return (
    <AppScreen>
      <SubscriptionBlockedState />
    </AppScreen>
  );
}
