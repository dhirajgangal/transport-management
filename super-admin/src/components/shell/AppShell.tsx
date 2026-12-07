import { useMutation, useQuery } from '@tanstack/react-query'
import { Fragment, useEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import {
  Activity,
  Bell,
  Building2,
  ChevronDown,
  ChevronRight,
  ClipboardList,
  Clock3,
  CreditCard,
  FileBarChart,
  HeartPulse,
  Languages,
  Layers,
  LayoutDashboard,
  LifeBuoy,
  LogOut,
  Menu,
  Monitor,
  Moon,
  PanelLeftClose,
  PanelLeftOpen,
  Radio,
  Settings,
  Shield,
  Sun,
  Truck,
  Users,
  Wallet,
  X,
  type LucideIcon,
} from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link, NavLink, Outlet, useLocation } from 'react-router'
import { notificationUnread } from '@/api/inbox'
import { logout, updatePreferences } from '@/api/session'
import { Brand } from '@/components/Brand'
import { Drawer, DropdownMenu } from '@/components/overlays'
import { useCardTables } from '@/components/useCardTables'
import { breadcrumbs, type Crumb } from '@/components/shell/breadcrumbs'
import { useCrumbStore } from '@/components/shell/crumbName'
import { ErrorState, IconButton } from '@/components/ui'
import { useSession } from '@/features/auth/session'
import { endSession } from '@/features/auth/sessionBoundary'
import { cn } from '@/lib/cn'
import { useUi, type LocaleChoice, type ThemeChoice } from '@/state/ui'

type NavItem = { to: string; label: string; icon: LucideIcon; status?: 'nav.later' | 'nav.blocked' }

const groups: { label: string; items: NavItem[] }[] = [
  {
    label: 'nav.groupCustomers',
    items: [
      { to: '/', label: 'nav.dashboard', icon: LayoutDashboard },
      { to: '/companies', label: 'nav.companies', icon: Building2 },
      { to: '/subscriptions', label: 'nav.subscriptions', icon: CreditCard },
    ],
  },
  {
    label: 'nav.groupCommercial',
    items: [
      { to: '/plans', label: 'nav.plans', icon: ClipboardList },
      { to: '/features', label: 'nav.features', icon: Layers },
      { to: '/billing', label: 'nav.billing', icon: Wallet },
    ],
  },
  {
    label: 'nav.groupService',
    items: [
      { to: '/reports', label: 'nav.reports', icon: FileBarChart },
      { to: '/support', label: 'nav.supportAccess', icon: LifeBuoy },
      { to: '/notifications', label: 'nav.notifications', icon: Bell },
    ],
  },
  {
    label: 'nav.groupAdministration',
    items: [
      { to: '/users', label: 'nav.usersRoles', icon: Users },
      { to: '/audit', label: 'nav.audit', icon: Shield },
      { to: '/settings', label: 'nav.settings', icon: Settings },
    ],
  },
]

const comingSoon: NavItem[] = [
  { to: '/later/fleet-analytics', label: 'nav.fleetAnalytics', icon: Truck, status: 'nav.later' },
  { to: '/blocked/integration-health', label: 'nav.integrationHealth', icon: HeartPulse, status: 'nav.blocked' },
  { to: '/blocked/fastag-providers', label: 'nav.fastagProviders', icon: Radio, status: 'nav.blocked' },
  { to: '/blocked/gps-retention', label: 'nav.gpsRetention', icon: Activity, status: 'nav.blocked' },
]

function SidebarLink({ item, collapsed, onNavigate }: { item: NavItem; collapsed: boolean; onNavigate: () => void }) {
  const { t } = useTranslation()
  const labelRef = useRef<HTMLSpanElement>(null)
  const [tip, setTip] = useState<{ top: number; left: number; align: 'left' | 'right' } | null>(null)
  const label = t(item.label)
  const Icon = item.icon
  const tipId = `nav-tip-${item.to.replace(/[^a-z0-9]+/gi, '-')}`

  function show(current: HTMLElement) {
    const node = labelRef.current
    const clipped = collapsed || (node !== null && node.scrollWidth > node.clientWidth + 1)
    if (!clipped) return
    const rect = current.getBoundingClientRect()
    const preferRight = rect.right + 180 < window.innerWidth
    setTip({ top: rect.top + rect.height / 2, left: preferRight ? rect.right + 8 : rect.left - 8, align: preferRight ? 'left' : 'right' })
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
        className={({ isActive }) => cn(
          'relative flex min-h-control items-center gap-2.5 rounded-control px-2.5 py-1 text-sm font-medium',
          collapsed && 'justify-center px-0',
          isActive
            ? 'brand-active text-white [&_span]:text-white'
            : 'text-sidebar-ink hover:bg-white/7 hover:text-white',
          item.status && !isActive && 'text-sidebar-muted',
        )}
      >
        <Icon aria-hidden="true" className="size-4 shrink-0" />
        {collapsed ? <span className="sr-only">{label}</span> : (
          // The status sits under the label so that long names keep the full width.
          <span className="flex min-w-0 flex-1 flex-col">
            <span ref={labelRef} data-nav-label className="block truncate">{label}</span>
            {item.status ? <span className="block text-[10px] leading-3.5 font-normal text-sidebar-muted">{t(item.status)}</span> : null}
          </span>
        )}
      </NavLink>
      {tip ? createPortal(
        <span
          id={tipId}
          role="tooltip"
          style={{ top: tip.top, left: tip.left }}
          className={cn('pointer-events-none fixed z-(--z-popover) max-w-xs -translate-y-1/2 rounded-control border border-white/10 bg-sidebar px-2.5 py-1.5 text-xs font-medium whitespace-nowrap text-white shadow-overlay', tip.align === 'right' && '-translate-x-full')}
        >
          <span aria-hidden="true" className={cn('absolute top-1/2 size-2 -translate-y-1/2 rotate-45 bg-sidebar', tip.align === 'right' ? '-right-1' : '-left-1')} />
          {label}
          {item.status ? <span className="ml-1.5 font-normal text-sidebar-muted">{t(item.status)}</span> : null}
        </span>,
        document.body,
      ) : null}
    </>
  )
}

/** Closed until asked for, except while one of its screens is open. */
function ComingSoon({ collapsed, onNavigate }: { collapsed: boolean; onNavigate: () => void }) {
  const { t } = useTranslation()
  const { pathname } = useLocation()
  const [chosen, setChosen] = useState<boolean | null>(null)
  const open = chosen ?? comingSoon.some((item) => item.to === pathname)
  return (
    <div className="border-t border-white/10 pt-3">
      <button
        type="button"
        aria-expanded={open}
        aria-label={collapsed ? t('nav.groupUnavailable') : undefined}
        title={collapsed ? t('nav.groupUnavailable') : undefined}
        onClick={() => setChosen(!open)}
        className={cn('flex min-h-control w-full items-center gap-2 rounded-control px-2.5 text-[10px] font-semibold tracking-[0.12em] text-sidebar-muted uppercase hover:bg-white/7 hover:text-white', collapsed && 'justify-center px-0')}
      >
        {collapsed ? <Clock3 aria-hidden="true" className="size-4" /> : <span className="flex-1 text-left">{t('nav.groupUnavailable')}</span>}
        {collapsed ? null : <ChevronDown aria-hidden="true" className={cn('size-3.5 transition-transform', open && 'rotate-180')} />}
      </button>
      {open ? (
        <div className="mt-0.5 flex flex-col gap-0.5">
          {comingSoon.map((item) => <SidebarLink key={item.to} item={item} collapsed={collapsed} onNavigate={onNavigate} />)}
        </div>
      ) : null}
    </div>
  )
}

function Navigation({ collapsed, onNavigate }: { collapsed: boolean; onNavigate: () => void }) {
  const { t } = useTranslation()
  return (
    <nav aria-label={t('common.menu')} className="sidebar-scroll flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto">
      {groups.map((group) => (
        <div key={group.label}>
          {collapsed ? (
            <p className="mx-2 mb-2 border-t border-white/10"><span className="sr-only">{t(group.label)}</span></p>
          ) : (
            <p className="mb-1 px-2.5 text-[10px] font-semibold tracking-[0.12em] text-sidebar-muted uppercase">{t(group.label)}</p>
          )}
          <div className="flex flex-col gap-0.5">
            {group.items.map((item) => <SidebarLink key={item.to} item={item} collapsed={collapsed} onNavigate={onNavigate} />)}
          </div>
        </div>
      ))}
      <ComingSoon collapsed={collapsed} onNavigate={onNavigate} />
    </nav>
  )
}

function initials(name: string | undefined): string {
  const parts = (name ?? '').trim().split(/\s+/).filter(Boolean)
  if (parts.length === 0) return 'TP'
  return parts.slice(0, 2).map((part) => part[0]?.toUpperCase() ?? '').join('')
}

function NotificationBell() {
  const { t } = useTranslation()
  const unread = useQuery({ queryKey: ['platform-notification-count'], queryFn: ({ signal }) => notificationUnread(signal) })
  const count = unread.data?.data.unread_count ?? 0
  return (
    <Link to="/notifications" aria-label={t('notifications.title')} className="relative grid size-control shrink-0 place-items-center rounded-control border border-line text-muted hover:border-line-strong hover:bg-hover hover:text-ink">
      <Bell aria-hidden="true" className="size-4" />
      {count > 0 ? <span className="absolute top-1 right-1 grid h-3.5 min-w-3.5 place-items-center rounded-full bg-primary px-1 text-[9px] font-bold text-white">{count}</span> : null}
    </Link>
  )
}

/** The account whose saved theme has been applied; later choices are the person's own. */
let themeAppliedFor: number | null = null

const headerSelect = 'h-control appearance-none rounded-control border border-line bg-surface pr-6 pl-7 text-xs font-medium hover:border-line-strong hover:bg-hover disabled:opacity-50'

function HeaderSelect({ icon: Icon, children }: { icon: LucideIcon; children: React.ReactNode }) {
  return (
    <span className="relative inline-flex shrink-0">
      <Icon aria-hidden="true" className="pointer-events-none absolute top-1/2 left-2 size-3.5 -translate-y-1/2 text-muted" />
      {children}
      <ChevronDown aria-hidden="true" className="pointer-events-none absolute top-1/2 right-1.5 size-3 -translate-y-1/2 text-muted" />
    </span>
  )
}

export function AppShell() {
  const { t, i18n } = useTranslation()
  const location = useLocation()
  const session = useSession()
  const { sidebarCollapsed, toggleSidebar, mobileNavOpen, setMobileNavOpen, theme, setTheme, setLocale } = useUi()
  const column = useRef<HTMLDivElement>(null)
  const recordName = useCrumbStore((state) => state.name)
  const trail = breadcrumbs(location.pathname)
  const crumbText = (crumb: Crumb) => crumb.label === 'crumbs.record' && recordName ? recordName : t(crumb.label, { ...crumb.params })
  const user = session.data?.user
  useCardTables()

  const accountId = user?.id
  const accountTheme = user?.preferred_theme
  useEffect(() => {
    if (!accountId || themeAppliedFor === accountId) return
    themeAppliedFor = accountId
    if (accountTheme) setTheme(accountTheme)
  }, [accountId, accountTheme, setTheme])

  // A new page starts at the top, as a full page load would.
  useEffect(() => {
    if (column.current) column.current.scrollTop = 0
  }, [location.pathname])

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

  const closeMobile = () => setMobileNavOpen(false)
  const ThemeIcon = theme === 'dark' ? Moon : theme === 'light' ? Sun : Monitor

  return (
    <div className="grid min-h-screen w-full grid-cols-[minmax(0,1fr)] md:h-dvh md:grid-cols-[auto_minmax(0,1fr)] md:overflow-hidden">
      <a href="#content" className="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-(--z-toast) focus:rounded-control focus:bg-surface focus:px-3 focus:py-2 focus:text-sm focus:font-semibold focus:text-link focus:shadow-overlay">{t('common.skipToContent')}</a>
      <aside className={cn('hidden h-dvh flex-col overflow-hidden brand-sidebar bg-sidebar py-4 text-sidebar-ink md:flex', sidebarCollapsed ? 'w-sidebar-collapsed px-2' : 'w-sidebar px-3')}>
        <Brand collapsed={sidebarCollapsed} className={cn('mb-4', !sidebarCollapsed && 'px-1.5')} />
        <Navigation collapsed={sidebarCollapsed} onNavigate={closeMobile} />
        {sidebarCollapsed ? null : <p className="mt-3 border-t border-white/10 px-2.5 pt-3 text-2xs text-sidebar-muted">{t('common.restricted')}</p>}
      </aside>

      <Drawer open={mobileNavOpen} label={t('common.menu')} onClose={closeMobile} testId="mobile-nav" className="sidebar-scroll w-sidebar overflow-y-auto brand-sidebar bg-sidebar px-3 py-4 text-sidebar-ink md:hidden">
        <div className="mb-4 flex items-center justify-between gap-2">
          <Brand className="px-1.5" />
          <button type="button" aria-label={t('common.close')} onClick={closeMobile} className="grid size-control shrink-0 place-items-center rounded-control text-white hover:bg-white/10">
            <X aria-hidden="true" className="size-4" />
          </button>
        </div>
        <Navigation collapsed={false} onNavigate={closeMobile} />
      </Drawer>

      <div ref={column} data-scroll-root className="w-full max-w-full min-w-0 md:overflow-y-auto">
        <header className="sticky top-0 z-(--z-header) flex min-h-header items-center gap-1.5 border-b border-line bg-surface px-3 sm:gap-2 md:px-5">
          <IconButton label={t('common.menu')} className="md:hidden" onClick={() => setMobileNavOpen(true)}>
            <Menu aria-hidden="true" className="size-[18px]" />
          </IconButton>
          <IconButton label={t('common.menu')} className="hidden md:inline-flex" aria-expanded={!sidebarCollapsed} onClick={toggleSidebar}>
            {sidebarCollapsed ? <PanelLeftOpen aria-hidden="true" className="size-[18px]" /> : <PanelLeftClose aria-hidden="true" className="size-[18px]" />}
          </IconButton>
          <div className="hidden min-w-0 flex-1 items-center gap-1.5 overflow-hidden text-xs whitespace-nowrap text-muted lg:flex" data-testid="breadcrumbs">
            <span className="hidden lg:inline">{t('common.platform')}</span>
            {trail.map((crumb, index) => (
              <Fragment key={`${crumb.label}-${index}`}>
                <ChevronRight aria-hidden="true" className={cn('size-3 shrink-0', index === 0 && 'hidden lg:block')} />
                {crumb.to
                  ? <Link className="hover:text-link hover:underline" to={crumb.to}>{crumbText(crumb)}</Link>
                  : <span className={cn('truncate', index === trail.length - 1 && 'font-semibold text-ink')} aria-current={index === trail.length - 1 ? 'page' : undefined}>{crumbText(crumb)}</span>}
              </Fragment>
            ))}
          </div>
          <div className="ml-auto flex shrink-0 items-center gap-1 sm:gap-2">
            <HeaderSelect icon={ThemeIcon}>
              <select data-testid="theme-switch" aria-label={t('common.theme')} className={cn(headerSelect, 'w-[5.5rem] sm:w-28')} disabled={themeSave.isPending} value={theme} onChange={(event) => onTheme(event.target.value as ThemeChoice)}>
                <option value="light">{t('common.light')}</option>
                <option value="dark">{t('common.dark')}</option>
                <option value="system">{t('common.system')}</option>
              </select>
            </HeaderSelect>
            <HeaderSelect icon={Languages}>
              <select data-testid="language-switch" aria-label={t('common.language')} className={cn(headerSelect, 'w-20')} disabled={localeSave.isPending} value={i18n.language} onChange={(event) => onLocale(event.target.value as LocaleChoice)}>
                <option value="en">EN</option>
                <option value="hi">HI</option>
                <option value="gu">GU</option>
              </select>
            </HeaderSelect>
            <NotificationBell />
            <DropdownMenu
              header={<><p className="font-semibold">{user?.name}</p><p className="text-xs text-muted">{user?.email}</p></>}
              items={[
                { label: t('nav.profile'), to: '/profile' },
                ...(user?.platform_role === 'super_admin' ? [{ label: t('security.manageSessions'), to: `/users/sessions?user=${user.id}` }] : []),
                { label: t('common.logout'), onSelect: () => void endSession(logout) },
              ]}
              trigger={(
                <button type="button" aria-label={t('nav.profile')} className="flex h-control items-center gap-2 rounded-control border border-transparent px-1 text-left hover:border-line hover:bg-hover lg:pr-2">
                  <span aria-hidden="true" className="grid size-7 shrink-0 place-items-center rounded-full bg-info-soft text-2xs font-bold text-info">{initials(user?.name)}</span>
                  <span className="hidden max-w-36 leading-tight lg:block">
                    <span className="block truncate text-xs font-semibold">{user?.name}</span>
                    <span className="block truncate text-2xs text-muted" data-testid="header-role">{user?.platform_role ? t(`roles.${user.platform_role}`) : t('common.unknown')}</span>
                  </span>
                </button>
              )}
            />
            <IconButton label={t('common.logout')} className="border border-line text-ink" onClick={() => void endSession(logout)}>
              <LogOut aria-hidden="true" className="size-4" />
            </IconButton>
          </div>
        </header>
        <main id="content" tabIndex={-1} className="mx-auto w-full max-w-content min-w-0 px-3 py-4 md:px-5">
          {themeSave.isError ? <div className="mb-4"><ErrorState message={t('common.themeUnsaved')} retryLabel={t('common.retry')} onRetry={() => themeSave.mutate(themeSave.variables)} /></div> : null}
          {localeSave.isError ? <div className="mb-4"><ErrorState message={t('common.localeUnsaved')} retryLabel={t('common.retry')} onRetry={() => localeSave.mutate(localeSave.variables)} /></div> : null}
          <Outlet />
          <p className="mt-6 text-2xs text-muted">{t('common.footerMark')}</p>
        </main>
      </div>
    </div>
  )
}
