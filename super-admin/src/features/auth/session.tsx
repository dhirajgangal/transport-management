import { useQuery } from '@tanstack/react-query'
import { fetchSession } from '@/api/session'

export function useSession() {
  return useQuery({
    queryKey: ['platform-session'],
    queryFn: ({ signal }) => fetchSession(signal),
    retry: false,
  })
}
