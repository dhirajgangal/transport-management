import { useLocalSearchParams } from 'expo-router';

import { ResetPasswordScreen } from '@/features/auth/AccountScreens';

export default function ResetPasswordRoute() {
  const { login } = useLocalSearchParams<{ login?: string }>();
  return <ResetPasswordScreen login={login} />;
}
