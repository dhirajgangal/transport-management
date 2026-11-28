import { Navigate, Outlet } from 'react-router'
import { Skeleton } from '@/components/ui'
import { useSession } from '@/features/auth/session'
import { ApiRequestError } from '@/api/errors'

import { useSessionLock } from '@/features/auth/sessionBoundary'

export function RequirePlatform() {
  const lock = useSessionLock((state) => state.lock)
  return lock ? <Navigate to="/login" replace /> : <VerifiedPlatform />
}

function VerifiedPlatform() {
  const session = useSession()
  if (session.isLoading) return <div className="p-6"><Skeleton className="h-10 w-40" /></div>
  if (session.error instanceof ApiRequestError && session.error.code === 'forbidden') {
    return <Navigate to="/access-denied" replace />
  }
  if (!session.data) return <Navigate to="/login" replace />
  if (!session.data.user.is_platform_admin) return <Navigate to="/access-denied" replace />
  // MFA is mandatory: the server reports unsatisfied until it is set up and verified in this session.
  if (!session.data.mfa_satisfied) return <Navigate to="/mfa" replace />
  return <Outlet />
}
