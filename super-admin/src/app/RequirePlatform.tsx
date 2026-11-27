import { Navigate, Outlet } from 'react-router'
import { Skeleton } from '@/components/ui'
import { useSession } from '@/features/auth/session'
import { ApiRequestError } from '@/api/errors'

export function RequirePlatform() {
  const session = useSession()
  if (session.isLoading) return <div className="p-6"><Skeleton className="h-10 w-40" /></div>
  if (session.error instanceof ApiRequestError && session.error.code === 'forbidden') {
    return <Navigate to="/access-denied" replace />
  }
  if (!session.data) return <Navigate to="/login" replace />
  if (session.data.user.mfa_enabled && !session.data.mfa_satisfied) return <Navigate to="/mfa" replace />
  if (!session.data.user.is_platform_admin) return <Navigate to="/access-denied" replace />
  return <Outlet />
}
