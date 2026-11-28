import type { QueryClient } from '@tanstack/react-query'

/** Seeds a signed-in platform session so screens see the given role without a network read. */
export function seedPlatformSession(client: QueryClient, role: 'super_admin' | 'support' | null = 'super_admin') {
  client.setQueryDefaults(['platform-session'], { staleTime: Infinity })
  client.setQueryData(['platform-session'], {
    mfa_satisfied: true,
    user: { id: 1, name: 'Platform Admin', email: 'admin@transportpro.test', platform_role: role, is_platform_admin: true },
  })
}
