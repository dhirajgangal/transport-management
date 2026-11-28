import { QueryClient } from '@tanstack/react-query'
import { create } from 'zustand'
import { ApiRequestError } from '@/api/errors'

export const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      retry: (count, error) => {
        if (error instanceof ApiRequestError && [401, 403, 419, 422].includes(error.status)) return false
        return count < 1
      },
    },
    mutations: { retry: false },
  },
})

type Lock = 'expired' | 'signing-out' | 'logout-failed' | 'signed-out' | null
const key = 'transportpro-platform-lock'
function readLock(): Lock {
  const value = localStorage.getItem(key)
  if (value === 'signing-out' || value === 'logout-failed') return 'logout-failed'
  return value === null ? null : 'signed-out'
}

export const useSessionLock = create<{ lock: Lock }>(() => ({ lock: readLock() }))
let generation = 0
export const sessionGeneration = () => generation

function replaceSession(lock: Lock) {
  generation++
  useSessionLock.setState({ lock })
  queryClient.clear()
}

function setLock(lock: Lock) {
  if (lock) localStorage.setItem(key, lock)
  else localStorage.removeItem(key)
  replaceSession(lock)
}

window.addEventListener('storage', (event) => {
  if (event.key === key || event.key === null) replaceSession(readLock())
})

export function expireSession() {
  if (!useSessionLock.getState().lock) setLock('expired')
}

export function startSession() {
  setLock(null)
}

export async function endSession(revoke: () => Promise<void>) {
  if (useSessionLock.getState().lock === 'signing-out') return
  setLock('signing-out')
  try {
    await revoke()
    setLock('signed-out')
  } catch (error) {
    setLock(error instanceof ApiRequestError && error.status === 401 ? 'signed-out' : 'logout-failed')
  }
}
