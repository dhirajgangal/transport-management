import { create } from 'zustand'
import { persist } from 'zustand/middleware'

export type ThemeChoice = 'light' | 'dark' | 'system'
export type LocaleChoice = 'en' | 'hi' | 'gu'

type UiState = {
  theme: ThemeChoice
  locale: LocaleChoice
  sidebarCollapsed: boolean
  mobileNavOpen: boolean
  setTheme: (theme: ThemeChoice) => void
  setLocale: (locale: LocaleChoice) => void
  toggleSidebar: () => void
  setMobileNavOpen: (open: boolean) => void
}

export const useUi = create<UiState>()(
  persist(
    (set) => ({
      theme: 'system',
      locale: 'en',
      sidebarCollapsed: false,
      mobileNavOpen: false,
      setTheme: (theme) => set({ theme }),
      setLocale: (locale) => set({ locale }),
      toggleSidebar: () => set((state) => ({ sidebarCollapsed: !state.sidebarCollapsed })),
      setMobileNavOpen: (mobileNavOpen) => set({ mobileNavOpen }),
    }),
    {
      name: 'transportpro-super-admin-ui',
      partialize: (state) => ({
        theme: state.theme,
        locale: state.locale,
        sidebarCollapsed: state.sidebarCollapsed,
      }),
    },
  ),
)
