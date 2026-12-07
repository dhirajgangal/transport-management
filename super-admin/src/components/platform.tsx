import { ChevronLeft, ChevronRight, Search, X, type LucideIcon } from 'lucide-react'
import type { InputHTMLAttributes, ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { Button, cardStyles, ErrorState, IconButton, LoadingState, Select, TextField } from '@/components/ui'
import { cn } from '@/lib/cn'

/* ------------------------------------------------------------ Page header */

export function PageHeader({ title, subtitle, description, badge, actions }: {
  title: string
  subtitle?: string
  description?: string
  badge?: ReactNode
  actions?: ReactNode
}) {
  return (
    <header className="mb-4 flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
      <div className="min-w-0 flex-1 basis-72">
        <div className="flex flex-wrap items-center gap-x-2.5 gap-y-1">
          <h1 className="text-title font-bold text-balance break-words">{title}</h1>
          {badge}
        </div>
        {subtitle ? <p className="text-sm font-medium">{subtitle}</p> : null}
        {description ? <p className="mt-0.5 max-w-3xl text-sm text-muted">{description}</p> : null}
      </div>
      {actions ? <div className="flex min-w-0 flex-wrap items-center gap-2">{actions}</div> : null}
    </header>
  )
}

/** A capability the product does not offer yet, stated rather than drawn as a dead button. */
export function DeferredNote({ label, reason }: { label: string; reason: string }) {
  return (
    <p className="inline-flex max-w-sm items-center gap-1.5 text-xs text-muted">
      <span className="font-semibold">{label}:</span>
      <span>{reason}</span>
    </p>
  )
}

/** The save and cancel row of a long form. It stays in reach while the form scrolls. */
export function FormActions({ children }: { children: ReactNode }) {
  return <div className="sticky bottom-0 z-10 -mx-3 flex flex-wrap items-center justify-end gap-2 border-t border-line bg-canvas/95 px-3 py-3 md:-mx-5 md:px-5">{children}</div>
}

/* --------------------------------------------------------------- Metrics */

export function StatGrid({ children, columns = 4, className }: { children: ReactNode; columns?: 3 | 4 | 5 | 6; className?: string }) {
  const wide = { 3: 'lg:grid-cols-3', 4: 'lg:grid-cols-4', 5: 'lg:grid-cols-3 xl:grid-cols-5', 6: 'md:grid-cols-3 xl:grid-cols-6' }
  return <div className={cn('mb-4 grid grid-cols-2 gap-3', wide[columns], className)}>{children}</div>
}

const accents = {
  info: 'bg-info-soft text-info',
  ok: 'bg-success-soft text-success',
  warn: 'bg-warning-soft text-warning',
  bad: 'bg-danger-soft text-danger',
  neutral: 'bg-hover text-muted',
}

/** `emphasis` is for the two or three figures a screen leads with. */
export function StatCard({ label, value, hint, testId, icon: Icon, to, tone = 'neutral', emphasis }: {
  label: string
  value: ReactNode
  hint?: ReactNode
  testId?: string
  icon?: LucideIcon
  to?: string
  tone?: keyof typeof accents
  emphasis?: boolean
}) {
  const body = (
    <>
      <div className="flex items-start justify-between gap-2">
        <p className={cn('min-w-0 font-medium text-muted', emphasis ? 'text-sm' : 'text-xs')}>{label}</p>
        {Icon ? (
          <span aria-hidden="true" className={cn('grid shrink-0 place-items-center rounded-control', emphasis ? 'size-10' : 'size-7', accents[tone])}>
            <Icon className={emphasis ? 'size-5' : 'size-3.5'} />
          </span>
        ) : null}
      </div>
      <div className={cn('font-bold break-words tabular-nums', emphasis ? 'mt-1 text-metric sm:text-hero' : 'mt-1.5 text-metric')} data-testid={testId}>{value}</div>
      {hint ? <p className={cn('mt-auto pt-1.5 text-2xs text-muted', !emphasis && 'max-sm:hidden')}>{hint}</p> : null}
    </>
  )
  const className = cn(cardStyles, 'flex h-full flex-col', emphasis ? 'px-4 py-3 sm:px-5 sm:py-4' : 'px-4 py-3')
  return to
    ? <Link to={to} className={cn(className, 'transition-[border-color,box-shadow,translate] hover:-translate-y-0.5 hover:border-line-strong hover:shadow-raised')}>{body}</Link>
    : <article className={className}>{body}</article>
}

/**
 * The key facts of one record in a single divided card. Detail pages use this; the large stat
 * cards are for dashboards and lists.
 */
export function SummaryStrip({ items }: { items: Array<{ label: string; value: ReactNode; hint?: ReactNode; testId?: string }> }) {
  return (
    <dl className={cn(cardStyles, 'grid grid-cols-2 gap-px overflow-hidden bg-line lg:grid-cols-4')}>
      {items.map((item) => (
        <div key={item.label} className="min-w-0 bg-surface px-4 py-2.5">
          <dt className="text-2xs font-medium text-muted">{item.label}</dt>
          <dd className="mt-0.5 text-lg leading-snug font-semibold break-words tabular-nums" data-testid={item.testId}>{item.value}</dd>
          {item.hint ? <dd className="text-2xs text-muted">{item.hint}</dd> : null}
        </div>
      ))}
    </dl>
  )
}

export function UnavailableState({ label }: { label: string }) {
  return <span className="text-sm font-medium text-muted">{label}</span>
}

/* ---------------------------------------------------------------- Tables */

/**
 * The card around a table: heading, filter bar, loading, error, horizontally scrolling body and
 * pagination, in that order, on every list screen.
 */
export function DataTable({ title, note, action, toolbar, footer, loading, error, onRetry, className, id, children }: {
  title?: string
  note?: string
  action?: ReactNode
  toolbar?: ReactNode
  footer?: ReactNode
  loading?: boolean
  error?: string | null
  onRetry?: () => void
  className?: string
  id?: string
  children: ReactNode
}) {
  const { t } = useTranslation()
  return (
    <section id={id} className={cn(cardStyles, 'max-w-full overflow-hidden', className)}>
      {title ? (
        <header className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 px-4 py-3">
          <div className="min-w-0">
            <h2 className="text-base font-semibold">{title}</h2>
            {note ? <p className="text-xs text-muted">{note}</p> : null}
          </div>
          {action}
        </header>
      ) : null}
      {toolbar ? <div className={cn('px-4 pb-3', !title && 'pt-3')}>{toolbar}</div> : null}
      {loading ? <LoadingState label={t('common.loading')} className="border-t border-line" /> : null}
      {error ? <div className="border-t border-line p-4"><ErrorState message={error} onRetry={onRetry} retryLabel={t('common.retry')} /></div> : null}
      <div className="table-scroll">{children}</div>
      {footer ? <footer className="flex flex-wrap items-center justify-between gap-3 border-t border-line px-4 py-2 text-xs text-muted">{footer}</footer> : null}
    </section>
  )
}

/** On a phone the search takes a full row and the selects share the next. `onClear` shows while a filter is set. */
export function FilterBar({ children, hint, onClear }: { children: ReactNode; hint?: ReactNode; onClear?: () => void }) {
  const { t } = useTranslation()
  return (
    <div>
      <div className="grid grid-cols-2 items-center gap-2 sm:flex sm:flex-wrap">
        {children}
        {onClear ? <Button type="button" tone="ghost" size="sm" onClick={onClear}><X aria-hidden="true" className="size-3.5" />{t('lists.clearFilters')}</Button> : null}
      </div>
      {hint ? <p className="mt-1.5 text-2xs text-muted">{hint}</p> : null}
    </div>
  )
}

export function SearchInput({ label, className, ...props }: InputHTMLAttributes<HTMLInputElement> & { label: string }) {
  return (
    <label className={cn('relative col-span-2 block w-full sm:max-w-xs', className)}>
      <Search aria-hidden="true" className="pointer-events-none absolute top-1/2 left-3 size-3.5 -translate-y-1/2 text-muted" />
      <TextField type="search" aria-label={label} placeholder={label} className="pl-9" {...props} />
    </label>
  )
}

export function FilterSelect({ label, value, onChange, options }: {
  label: string
  value: string
  onChange: (value: string) => void
  options: Array<{ value: string; label: string }>
}) {
  return (
    <Select aria-label={label} wrapperClassName="w-full sm:w-44" value={value} onChange={(event) => onChange(event.target.value)}>
      {options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
    </Select>
  )
}

const avatarTones = ['bg-info-soft text-info', 'bg-success-soft text-success', 'bg-warning-soft text-warning', 'bg-hover text-ink']

/** A record's initials, name and reference. The same name always gets the same colour. */
export function Identity({ name, detail, to }: { name: string; detail?: ReactNode; to: string }) {
  const letters = name.trim().split(/\s+/).slice(0, 2).map((word) => [...word][0]?.toUpperCase() ?? '').join('')
  const tone = avatarTones[[...name].reduce((sum, char) => sum + char.codePointAt(0)!, 0) % avatarTones.length]
  return (
    <span className="flex min-w-0 items-center gap-2.5">
      <span aria-hidden="true" className={cn('grid size-8 shrink-0 place-items-center rounded-control text-2xs font-bold', tone)}>{letters}</span>
      <span className="min-w-0">
        <Link className={cn(rowTitle, 'block truncate')} to={to}>{name}</Link>
        {detail ? <span className="block truncate text-2xs text-muted">{detail}</span> : null}
      </span>
    </span>
  )
}

/** The single destination of a table row. */
export function RowLink({ label, to }: { label: string; to: string }) {
  return (
    <Link to={to} aria-label={label} className="inline-flex size-8 items-center justify-center rounded-control text-muted hover:bg-hover hover:text-ink">
      <ChevronRight aria-hidden="true" className="size-4" />
    </Link>
  )
}

export function Pagination({ page, pages, summary, onPrevious, onNext }: {
  page: number
  pages: number
  summary: string
  onPrevious: () => void
  onNext: () => void
}) {
  const { t } = useTranslation()
  return (
    <>
      <span>{summary}</span>
      <span className="ml-auto flex items-center gap-1">
        <IconButton label={t('common.previous')} disabled={page <= 1} onClick={onPrevious} className="size-control-sm">
          <ChevronLeft aria-hidden="true" className="size-4" />
        </IconButton>
        <span aria-current="page" className="min-w-14 text-center font-semibold text-ink tabular-nums">{page} / {pages}</span>
        <IconButton label={t('common.next')} disabled={page >= pages} onClick={onNext} className="size-control-sm">
          <ChevronRight aria-hidden="true" className="size-4" />
        </IconButton>
      </span>
    </>
  )
}

/** The styling of a record's main link inside a table cell. */
export const rowTitle = 'font-semibold text-ink hover:text-link hover:underline'
export const textLink = 'font-semibold text-link hover:underline'
