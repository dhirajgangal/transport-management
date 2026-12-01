import { useMutation } from '@tanstack/react-query'
import { endSession } from '@/features/auth/sessionBoundary'
import { useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import {
  Activity,
  Bell,
  Building2,
  ChevronRight,
  ClipboardList,
  CreditCard,
  FileBarChart,
  HeartPulse,
  Layers,
  LayoutDashboard,
  LifeBuoy,
  LogOut,
  Menu,
  Radio,
  Search,
  Settings,
  Shield,
  Truck,
  UserRound,
  Users,
  Wallet,
  X,
} from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { NavLink, Outlet, useLocation } from 'react-router'
import type { LucideIcon } from 'lucide-react'
import { logout, updatePreferences } from '@/api/session'
import { Button, ErrorState } from '@/components/ui'
import { NotificationBell, PageFooter } from '@/components/platform'
import { useUi, type LocaleChoice, type ThemeChoice } from '@/state/ui'
import { useSession } from '@/features/auth/session'
import { cn } from '@/lib/cn'

type NavItem = {
  to: string
  label: string
  state: 'ready' | 'phase8' | 'blocked'
}

const groups: { label: string; items: NavItem[] }[] = [
  {
    label: 'common.workspace',
    items: [
      { to: '/', label: 'nav.dashboard', state: 'ready' },
      { to: '/companies', label: 'nav.companies', state: 'ready' },
      { to: '/subscriptions', label: 'nav.subscriptions', state: 'ready' },
      { to: '/plans', label: 'nav.plans', state: 'ready' },
      { to: '/features', label: 'nav.features', state: 'ready' },
      { to: '/billing', label: 'nav.billing', state: 'ready' },
    ],
  },
  {
    label: 'common.governance',
    items: [
      { to: '/users', label: 'nav.usersRoles', state: 'ready' },
      { to: '/profile', label: 'nav.profile', state: 'ready' },
      { to: '/later/fleet-analytics', label: 'nav.fleetAnalytics', state: 'phase8' },
      { to: '/blocked/integration-health', label: 'nav.integrationHealth', state: 'blocked' },
      { to: '/reports', label: 'nav.reports', state: 'ready' },
    ],
  },
  {
    label: 'common.service',
    items: [
      { to: '/support', label: 'nav.supportAccess', state: 'ready' },
      { to: '/notifications', label: 'nav.notifications', state: 'ready' },
      { to: '/audit', label: 'nav.audit', state: 'ready' },
      { to: '/settings', label: 'nav.settings', state: 'ready' },
      { to: '/blocked/fastag-providers', label: 'nav.fastagProviders', state: 'blocked' },
      { to: '/blocked/gps-retention', label: 'nav.gpsRetention', state: 'blocked' },
    ],
  },
]

const icons: Record<string, LucideIcon> = {
  '/': LayoutDashboard,
  '/companies': Building2,
  '/subscriptions': CreditCard,
  '/later/subscriptions': CreditCard,
  '/plans': ClipboardList,
  '/features': Layers,
  '/billing': Wallet,
  '/blocked/payment-providers': Wallet,
  '/users': Users,
  '/later/users-roles': Users,
  '/profile': UserRound,
  '/later/fleet-analytics': Truck,
  '/blocked/integration-health': HeartPulse,
  '/reports': FileBarChart,
  '/later/reports': FileBarChart,
  '/support': LifeBuoy,
  '/notifications': Bell,
  '/audit': Shield,
  '/later/audit': Shield,
  '/settings': Settings,
  '/blocked/fastag-providers': Radio,
  '/blocked/gps-retention': Activity,
}

const crumbs: Record<string, string> = {
  '/': 'nav.dashboard',
  '/companies': 'nav.companies',
  '/plans': 'nav.plans',
  '/features': 'nav.features',
  '/settings': 'nav.settings',
  '/notifications': 'nav.notifications',
  '/support': 'nav.supportAccess',
  '/profile': 'nav.profile',
  '/subscriptions': 'nav.subscriptions',
  '/billing': 'nav.billing',
  '/reports': 'nav.reports',
  '/audit': 'nav.audit',
  '/users': 'nav.usersRoles',
}

function SidebarLink({
  item,
  label,
  status,
  collapsed,
  onNavigate,
}: {
  item: NavItem
  label: string
  status: string | null
  collapsed: boolean
  onNavigate: () => void
}) {
  const labelRef = useRef<HTMLSpanElement>(null)
  const [tip, setTip] = useState<{ top: number; left: number; align: 'left' | 'right' } | null>(null)
  const Icon = icons[item.to] ?? LayoutDashboard
  const tipId = `nav-tip-${item.to.replace(/[^a-z0-9]+/gi, '-')}`

  function show(current: HTMLElement) {
    const node = labelRef.current
    const clipped = collapsed || (node !== null && node.scrollWidth > node.clientWidth + 1)
    if (!clipped) return
    const rect = current.getBoundingClientRect()
    const preferRight = rect.right + 180 < window.innerWidth
    setTip({
      top: rect.top + rect.height / 2,
      left: preferRight ? rect.right + 8 : rect.left - 8,
      align: preferRight ? 'left' : 'right',
    })
  }

  return (
    <>
      <NavLink
        to={item.to}
        end={item.to === '/'}
        onClick={onNavigate}
        aria-describedby={tip ? tipId : undefined}
        onMouseEnter={(event) => show(event.currentTarget)}
        onMouseLeave={() => setTip(null)}
        onFocus={(event) => show(event.currentTarget)}
        onBlur={() => setTip(null)}
        className={({ isActive }) =>
          cn(
            'flex items-center gap-3 rounded-[9px] px-3 py-[9px] text-[13px] font-medium text-[var(--sidebar-ink)]',
            isActive ? 'bg-primary text-white' : 'hover:bg-white/10',
          )
        }
      >
        <Icon aria-hidden="true" size={18} className="shrink-0" />
        {collapsed ? <span className="sr-only">{label}</span> : (
          <span className="min-w-0 flex-1">
            <span ref={labelRef} data-nav-label className="block truncate leading-tight">{label}</span>
            {status ? (
              <span className="block text-[10px] tracking-wide text-[#9fb4d0] uppercase">{status}</span>
            ) : null}
          </span>
        )}
        {collapsed ? null : <ChevronRight aria-hidden="true" size={14} className="shrink-0 opacity-60" />}
      </NavLink>
      {tip ? createPortal(
        <span
          id={tipId}
          role="tooltip"
          style={{ top: tip.top, left: tip.left }}
          className={cn(
            'pointer-events-none fixed z-50 max-w-xs -translate-y-1/2 rounded-md bg-[#0a1d36] px-2 py-1 text-xs text-white shadow',
            tip.align === 'right' && '-translate-x-full',
          )}
        >
          {label}
        </span>,
        document.body,
      ) : null}
    </>
  )
}

function initials(name: string | undefined): string {
  const parts = (name ?? '').trim().split(/\s+/).filter(Boolean)
  if (parts.length === 0) return 'TP'
  return parts.slice(0, 2).map((part) => part[0]?.toUpperCase() ?? '').join('')
}

export function AppShell() {
  const { t, i18n } = useTranslation()
  const location = useLocation()
  const session = useSession()
  const { sidebarCollapsed, toggleSidebar, mobileNavOpen, setMobileNavOpen, theme, setTheme, setLocale } = useUi()
  const crumbKey = Object.keys(crumbs).find((path) => (path === '/' ? location.pathname === '/' : location.pathname.startsWith(path)))

  const localeSave = useMutation({ mutationFn: (locale: LocaleChoice) => updatePreferences({ locale }) })
  const themeSave = useMutation({ mutationFn: (preferred_theme: ThemeChoice) => updatePreferences({ preferred_theme }) })

  function onLocale(locale: LocaleChoice) {
    setLocale(locale)
    void i18n.changeLanguage(locale)
    localeSave.mutate(locale)
  }

  function onTheme(next: ThemeChoice) {
    setTheme(next)
    themeSave.mutate(next)
  }

  const nav = (
    <nav aria-label={t('common.menu')} className="sidebar-scroll flex min-h-0 flex-1 flex-col gap-2 overflow-y-auto">
      {groups.map((group) => (
        <div key={group.label}>
          <p className="mb-1.5 px-3 text-[10px] font-bold tracking-[0.14em] text-[#7f9abb] uppercase">
            {sidebarCollapsed ? <span className="sr-only">{t(group.label)}</span> : t(group.label)}
          </p>
          <div className="flex flex-col gap-0.5">
            {group.items.map((item) => (
              <SidebarLink
                key={item.to}
                item={item}
                label={t(item.label)}
                status={item.state === 'ready' ? null : item.state === 'blocked' ? t('nav.blocked') : t('nav.later')}
                collapsed={sidebarCollapsed}
                onNavigate={() => setMobileNavOpen(false)}
              />
            ))}
          </div>
        </div>
      ))}
    </nav>
  )

  const brand = (
    <div className={cn('flex items-center gap-2.5 px-2', sidebarCollapsed && 'justify-center px-0')}>
      <span className="grid h-10 w-10 shrink-0 place-items-center rounded-[12px] bg-primary text-white">
        <svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" strokeWidth="1.8">
          <path d="M3 7h11v8H3zM14 10h4l3 3v2h-7z" />
          <circle cx="7" cy="17.5" r="1.6" fill="currentColor" stroke="none" />
          <circle cx="17" cy="17.5" r="1.6" fill="currentColor" stroke="none" />
        </svg>
      </span>
      {sidebarCollapsed ? null : (
        <div>
          <div className="text-[23px] leading-none font-extrabold tracking-[-0.8px] text-white">
            Transport<span className="text-[#59b9ff]">Pro</span>
          </div>
          <div className="mt-1 text-[10px] tracking-[0.16em] text-[#9fb4d0] uppercase">{t('common.superAdmin')}</div>
        </div>
      )}
    </div>
  )

  return (
    <div className="grid min-h-screen w-full grid-cols-[minmax(0,1fr)] md:h-dvh md:grid-cols-[auto_minmax(0,1fr)] md:overflow-hidden">
      <aside
        className={cn(
          'hidden h-dvh flex-col overflow-hidden bg-[linear-gradient(160deg,#10294a,#0a1d36)] py-5 text-[var(--sidebar-ink)] md:flex',
          sidebarCollapsed ? 'w-16 px-2' : 'w-[242px] px-4',
        )}
      >
        {brand}
        <div className="mt-6 flex min-h-0 flex-1 flex-col">{nav}</div>
        {sidebarCollapsed ? null : (
          <div className="mt-4 border-t border-white/10 pt-4 text-xs">
            <p className="font-semibold text-white">{t('common.workspaceFoot')}</p>
            <p className="mt-1 text-[#a3bddc]">{t('common.restricted')}</p>
          </div>
        )}
      </aside>
      {mobileNavOpen ? (
        <div className="fixed inset-0 z-40 md:hidden">
          <button className="absolute inset-0 bg-black/40" aria-label={t('common.close')} onClick={() => setMobileNavOpen(false)} />
          <div data-testid="mobile-nav" className="sidebar-scroll relative flex h-dvh w-[242px] flex-col overflow-y-auto bg-[linear-gradient(160deg,#10294a,#0a1d36)] px-4 py-5 text-[var(--sidebar-ink)]">
            <div className="mb-4 flex items-start justify-between">
              {brand}
              <Button tone="ghost" type="button" className="text-white" onClick={() => setMobileNavOpen(false)} aria-label={t('common.close')}>
                <X size={18} />
              </Button>
            </div>
            {nav}
          </div>
        </div>
      ) : null}
      <div className="w-full min-w-0 max-w-full md:overflow-y-auto">
        <header className="flex min-h-16 flex-wrap items-center gap-2 border-b border-[var(--line)] bg-[var(--surface)] px-4 py-2 md:px-7">
          <Button tone="ghost" type="button" className="md:hidden" aria-label={t('common.menu')} onClick={() => setMobileNavOpen(true)}>
            <Menu size={18} />
          </Button>
          <Button tone="ghost" type="button" className="hidden md:inline-flex" aria-label={t('common.menu')} onClick={toggleSidebar}>
            <Menu size={18} />
          </Button>
          <p className="hidden min-w-0 truncate text-[12px] text-[var(--muted)] sm:block">
            {t('common.platform')}
            <span className="px-2">/</span>
            <strong className="font-semibold text-[var(--ink)]">{crumbKey ? t(crumbs[crumbKey]) : t('common.superAdmin')}</strong>
          </p>
          <div className="ml-auto flex min-w-0 flex-wrap items-center justify-end gap-2">
            <span className="hidden h-9 items-center gap-2 rounded-full border border-[var(--line)] px-3 text-[12px] text-[var(--muted)] lg:inline-flex">
              <Search size={15} aria-hidden="true" />
              {t('common.find')}
            </span>
            <NotificationBell />
            <select
              data-testid="theme-switch"
              aria-label={t('common.theme')}
              className="h-9 rounded-full border border-[var(--line)] bg-[var(--surface)] px-2 text-xs"
              disabled={themeSave.isPending}
              value={theme}
              onChange={(event) => void onTheme(event.target.value as ThemeChoice)}
            >
              <option value="light">{t('common.light')}</option>
              <option value="dark">{t('common.dark')}</option>
              <option value="system">{t('common.system')}</option>
            </select>
            <select
              data-testid="language-switch"
              aria-label={t('common.language')}
              className="h-9 rounded-full border border-[var(--line)] bg-[var(--surface)] px-2 text-xs"
              disabled={localeSave.isPending}
              value={i18n.language}
              onChange={(event) => void onLocale(event.target.value as LocaleChoice)}
            >
              <option value="en">EN</option>
              <option value="hi">HI</option>
              <option value="gu">GU</option>
            </select>
            <span className="grid h-9 w-9 place-items-center rounded-full bg-[#dbeafe] text-xs font-semibold text-primary" aria-hidden="true">
              {initials(session.data?.user.name)}
            </span>
            <span className="hidden text-[12px] leading-tight sm:block">
              <span className="block font-bold">{session.data?.user.name}</span>
              <span className="block text-[10px] text-[var(--muted)]" data-testid="header-role">{session.data?.user.platform_role ? t(`roles.${session.data.user.platform_role}`) : t('common.unknown')}</span>
            </span>
            <Button tone="ghost" type="button" className="text-[var(--ink)]" onClick={() => void endSession(logout)}>
              <LogOut size={16} />
              {t('common.logout')}
            </Button>
          </div>
        </header>
        <main className="min-w-0 max-w-full overflow-x-auto px-4 py-5 md:px-[30px] md:py-5">
          {themeSave.isError && <ErrorState message={t('common.themeUnsaved')} retryLabel={t('common.retry')} onRetry={() => themeSave.mutate(themeSave.variables)} />}
          {localeSave.isError && <ErrorState message={t('common.localeUnsaved')} retryLabel={t('common.retry')} onRetry={() => localeSave.mutate(localeSave.variables)} />}
          <Outlet />
          <PageFooter mark={t('common.footerMark')} />
        </main>
      </div>
    </div>
  )
}
