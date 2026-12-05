import { useQuery } from '@tanstack/react-query'
import { Bell, CalendarRange, ChevronLeft, ChevronRight, MoreHorizontal, Search, SlidersHorizontal } from 'lucide-react'
import { notificationUnread } from '@/api/inbox'
import type { InputHTMLAttributes, ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { Badge, Button, TextField } from '@/components/ui'
import { cn } from '@/lib/cn'

export function SectionEyebrow({ children }: { children: ReactNode }) {
  return <p className="text-[10px] font-extrabold tracking-[0.16em] text-primary uppercase">{children}</p>
}

export function PlatformPageHeader({
  eyebrow,
  title,
  subtitle,
  designGu,
  description,
  actions,
}: {
  eyebrow: string
  title: string
  subtitle?: string
  designGu?: string
  description?: string
  actions?: ReactNode
}) {
  const { i18n } = useTranslation()
  const gujaratiLine = designGu && i18n.language.startsWith('en') ? designGu : null
  return (
    <header className="mb-4 flex flex-wrap items-start justify-between gap-4">
      <div className="min-w-0">
        <SectionEyebrow>{eyebrow}</SectionEyebrow>
        <h1 className="page-title mt-1">{title}</h1>
        {gujaratiLine ? <p lang="gu" className="mt-1 text-[13px] text-[var(--muted)]">{gujaratiLine}</p> : null}
        {subtitle ? <p className="mt-1 text-sm text-[var(--muted)]">{subtitle}</p> : null}
        {description ? <p className="mt-1 max-w-3xl text-sm text-[var(--muted)]">{description}</p> : null}
      </div>
      {actions ? <div className="flex min-w-0 flex-wrap items-center gap-2">{actions}</div> : null}
    </header>
  )
}

export function PageActionBar({ children }: { children: ReactNode }) {
  return <div className="flex flex-wrap items-center gap-2">{children}</div>
}

export function CompactKpiCard({
  label,
  value,
  hint,
  testId,
  icon,
}: {
  label: string
  value: ReactNode
  hint: string
  testId?: string
  icon?: ReactNode
}) {
  return (
    <article className="flex min-h-[108px] items-start justify-between gap-3 rounded-[15px] border border-[var(--line)] bg-[var(--surface)] px-[18px] py-4 shadow-[0_3px_12px_#142c4a08]">
      <div className="min-w-0">
        <p className="text-[12px] font-semibold text-[var(--muted)]">{label}</p>
        <div className="mt-2 text-[26px] leading-[1.1] font-bold tracking-[-0.9px]" data-testid={testId}>{value}</div>
        <p className="mt-2 text-[11px] text-[var(--muted)]">{hint}</p>
      </div>
      {icon ? <span className="grid h-8 w-8 shrink-0 place-items-center rounded-[8px] bg-[#e8f1fc] text-primary dark:bg-[#23405f]">{icon}</span> : null}
    </article>
  )
}

export function KpiGrid({ children }: { children: ReactNode }) {
  return <div className="mb-4 grid gap-3.5 sm:grid-cols-2 xl:grid-cols-4">{children}</div>
}

export function DashboardChartCard({ title, aside, children }: { title: string; aside?: string; children: ReactNode }) {
  return (
    <section className="rounded-[15px] border border-[var(--line)] bg-[var(--surface)] shadow-[0_3px_12px_#142c4a08]">
      <header className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 px-5 pt-4 pb-2">
        <h2 className="min-w-0 text-[16px] font-bold tracking-[-0.25px] text-balance">{title}</h2>
        {aside ? <p className="max-w-full text-xs text-[var(--muted)]">{aside}</p> : null}
      </header>
      <div className="px-5 pb-4">{children}</div>
    </section>
  )
}

export function DataTableCard({
  title,
  note,
  toolbar,
  footer,
  children,
}: {
  title: string
  note?: string
  toolbar?: ReactNode
  footer?: ReactNode
  children: ReactNode
}) {
  return (
    <section className="min-w-0 max-w-full rounded-[15px] border border-[var(--line)] bg-[var(--surface)] shadow-[0_3px_12px_#142c4a08]">
      <header className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 px-5 pt-4">
        <h2 className="min-w-0 text-[16px] font-bold tracking-[-0.25px]">{title}</h2>
        {note ? <p className="max-w-full text-xs text-[var(--muted)]">{note}</p> : null}
      </header>
      {toolbar ? <div className="px-5 py-3">{toolbar}</div> : null}
      <div className="table-scroll">{children}</div>
      {footer ? <footer className="flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-sm text-[var(--muted)]">{footer}</footer> : null}
    </section>
  )
}

export function TableToolbar({ children }: { children: ReactNode }) {
  return <div className="flex flex-wrap items-center gap-2">{children}</div>
}

export function SearchField({ label, ...props }: InputHTMLAttributes<HTMLInputElement> & { label: string }) {
  return (
    <label className="relative block w-full max-w-xs">
      <Search aria-hidden="true" size={15} className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-[var(--muted)]" />
      <TextField aria-label={label} placeholder={label} className="h-10 rounded-full bg-[#f7fafd] pr-3 pl-9 dark:bg-[#13283f]" {...props} />
    </label>
  )
}

export function StatusFilter({
  label,
  value,
  onChange,
  options,
}: {
  label: string
  value: string
  onChange: (value: string) => void
  options: Array<{ value: string; label: string }>
}) {
  return (
    <select
      aria-label={label}
      className="h-10 rounded-full border border-[var(--line)] bg-[var(--surface)] px-3 text-sm"
      value={value}
      onChange={(event) => onChange(event.target.value)}
    >
      {options.map((option) => (
        <option key={option.value} value={option.value}>{option.label}</option>
      ))}
    </select>
  )
}

export function DeferredNote({ label, reason }: { label: string; reason: string }) {
  return (
    <p className="inline-flex max-w-sm items-center gap-2 text-[13px] text-[var(--muted)]">
      <span className="font-semibold text-[var(--ink)]">{label}</span>
      <span>{reason}</span>
    </p>
  )
}

export function DateRangeFilter({ label, reason }: { label: string; reason: string }) {
  return (
    <button type="button" disabled title={reason} className="inline-flex h-10 items-center gap-2 rounded-full border border-[var(--line)] px-3 text-sm text-[var(--muted)] opacity-70">
      <CalendarRange aria-hidden="true" size={14} />
      {label}
    </button>
  )
}

export function StatusPill({ children, tone = 'neutral' }: { children: ReactNode; tone?: 'neutral' | 'ok' | 'warn' | 'bad' }) {
  const dot = { neutral: 'bg-[#94a3b8]', ok: 'bg-[#059669]', warn: 'bg-[#d97706]', bad: 'bg-[#dc2626]' }
  return (
    <Badge tone={tone}>
      <span className={cn('mr-1 inline-block h-1.5 w-1.5 rounded-full', dot[tone])} />
      {children}
    </Badge>
  )
}

export function TableRowActions({ label, to }: { label: string; to: string }) {
  return (
    <Link to={to} aria-label={label} className="inline-flex h-8 w-8 items-center justify-center rounded-[8px] text-[var(--muted)] hover:bg-black/5">
      <MoreHorizontal size={16} />
    </Link>
  )
}

export function TablePagination({
  page,
  pages,
  previousLabel,
  nextLabel,
  summary,
  onPrevious,
  onNext,
}: {
  page: number
  pages: number
  previousLabel: string
  nextLabel: string
  summary: string
  onPrevious: () => void
  onNext: () => void
}) {
  return (
    <>
      <span>{summary}</span>
      <span className="flex items-center gap-2">
        <Button tone="ghost" type="button" disabled={page <= 1} aria-label={previousLabel} onClick={onPrevious}>
          <ChevronLeft size={16} />
        </Button>
        <span className="grid h-8 min-w-8 place-items-center rounded-[8px] bg-primary px-2 text-sm font-semibold text-white">{page}</span>
        <Button tone="ghost" type="button" disabled={page >= pages} aria-label={nextLabel} onClick={onNext}>
          <ChevronRight size={16} />
        </Button>
      </span>
    </>
  )
}

export function PageFooter({ mark }: { mark: string }) {
  return <p className="mt-4 text-xs text-[var(--muted)]">{mark}</p>
}

export function DetailSection({ title, children }: { title: string; children: ReactNode }) {
  return (
    <section className="rounded-[15px] border border-[var(--line)] bg-[var(--surface)] p-5 shadow-[0_3px_12px_#142c4a08]">
      <h2 className="mb-3 text-base font-semibold">{title}</h2>
      {children}
    </section>
  )
}

export function FormSection({ title, children }: { title?: string; children: ReactNode }) {
  return (
    <section className="rounded-[15px] border border-[var(--line)] bg-[var(--surface)] p-5 shadow-[0_3px_12px_#142c4a08]">
      {title ? <h2 className="mb-3 text-base font-semibold">{title}</h2> : null}
      {children}
    </section>
  )
}

export function UnavailableState({ label }: { label: string }) {
  return <span className="text-[15px] font-medium text-[var(--muted)]">{label}</span>
}

export function ShellFooter({ title, body }: { title: string; body: string }) {
  return (
    <div className="mt-4 border-t border-white/10 pt-4 text-xs">
      <p className="font-semibold text-white">{title}</p>
      <p className="mt-1 text-[#a3bddc]">{body}</p>
    </div>
  )
}

export function NavChevron() {
  return <ChevronRight aria-hidden="true" size={14} className="ml-auto shrink-0 opacity-70" />
}

export function NotificationBell() {
  const { t } = useTranslation()
  const unread = useQuery({ queryKey: ['platform-notification-count'], queryFn: ({ signal }) => notificationUnread(signal) })
  const count = unread.data?.data.unread_count ?? 0
  return (
    <Link to="/notifications" aria-label={t('notifications.title')} className="relative grid h-9 w-9 place-items-center rounded-full border border-[var(--line)] text-[var(--ink)]">
      <Bell size={15} />
      {count > 0 ? <span className="absolute -top-1 -right-1 grid h-4 min-w-4 place-items-center rounded-full bg-[#1264E8] px-1 text-[10px] text-white">{count}</span> : null}
    </Link>
  )
}

export function FilterButton({ label, reason }: { label: string; reason: string }) {
  return (
    <button type="button" disabled title={reason} className="inline-flex h-10 items-center gap-2 rounded-full border border-[var(--line)] px-3 text-sm text-[var(--muted)] opacity-70">
      <SlidersHorizontal aria-hidden="true" size={14} />
      {label}
    </button>
  )
}
