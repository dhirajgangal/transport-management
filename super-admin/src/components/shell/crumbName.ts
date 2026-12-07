import { useEffect } from 'react'
import { create } from 'zustand'

/** The name of the record on screen, which the breadcrumb shows instead of its number. */
export const useCrumbStore = create<{ name: string | null }>(() => ({ name: null }))

export function useCrumbName(name: string | null | undefined) {
  useEffect(() => {
    useCrumbStore.setState({ name: name ?? null })
    return () => useCrumbStore.setState({ name: null })
  }, [name])
}
