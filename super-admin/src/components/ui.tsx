import { Slot, Slottable } from '@radix-ui/react-slot'
import { cva, type VariantProps } from 'class-variance-authority'
import { AlertTriangle, CheckCircle2, ChevronDown, Info, Inbox, Loader2, XCircle } from 'lucide-react'
import { cn } from '@/lib/cn'
import type { ButtonHTMLAttributes, InputHTMLAttributes, ReactNode, SelectHTMLAttributes, TextareaHTMLAttributes } from 'react'

/* ---------------------------------------------------------------- Buttons */

const buttonStyles = cva(
  'inline-flex shrink-0 items-center justify-center gap-2 rounded-control border font-semibold whitespace-nowrap disabled:cursor-not-allowed disabled:opacity-50',
  {
    variants: {
      tone: {
        primary: 'border-transparent bg-primary text-white enabled:hover:bg-primary-hover [&:is(a)]:hover:bg-primary-hover',
        secondary: 'border-line-strong bg-surface text-ink enabled:hover:bg-hover [&:is(a)]:hover:bg-hover',
        ghost: 'border-transparent bg-transparent text-ink enabled:hover:bg-hover [&:is(a)]:hover:bg-hover',
        danger: 'border-transparent bg-danger-solid text-white enabled:hover:brightness-90',
        dangerOutline: 'border-line-strong bg-surface text-danger enabled:hover:bg-danger-soft',
      },
      size: {
        sm: 'h-control-sm px-2.5 text-xs',
        md: 'h-control px-3.5 text-sm',
        lg: 'h-control-lg px-5 text-base',
      },
    },
    defaultVariants: { tone: 'primary', size: 'md' },
  },
)

type ButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & VariantProps<typeof buttonStyles> & { asChild?: boolean; loading?: boolean }

export function Button({ tone, size, className, asChild, loading, disabled, children, ...props }: ButtonProps) {
  const Comp = asChild ? Slot : 'button'
  return (
    <Comp className={cn(buttonStyles({ tone, size }), className)} disabled={disabled || loading} aria-busy={loading || undefined} {...props}>
      {loading ? <Loader2 aria-hidden="true" className="size-3.5 animate-spin" /> : null}
      <Slottable>{children}</Slottable>
    </Comp>
  )
}

/** A square icon-only button. `label` is its accessible name. */
export function IconButton({ label, className, children, ...props }: ButtonHTMLAttributes<HTMLButtonElement> & { label: string }) {
  return (
    <button
      type="button"
      aria-label={label}
      className={cn('inline-flex size-control shrink-0 items-center justify-center rounded-control text-muted enabled:hover:bg-hover enabled:hover:text-ink disabled:cursor-not-allowed disabled:opacity-40', className)}
      {...props}
    >
      {children}
    </button>
  )
}

/* ------------------------------------------------------------------ Forms */

export const controlStyles = 'w-full min-w-0 rounded-control border border-line-strong bg-field px-3 text-sm font-normal text-ink placeholder:text-muted hover:border-muted/60 aria-invalid:border-danger disabled:cursor-not-allowed disabled:opacity-60 read-only:bg-subtle read-only:text-muted'

export function TextField({ className, ...props }: InputHTMLAttributes<HTMLInputElement>) {
  return <input className={cn(controlStyles, 'h-control', className)} {...props} />
}

export function TextArea({ className, ...props }: TextareaHTMLAttributes<HTMLTextAreaElement>) {
  return <textarea className={cn(controlStyles, 'min-h-24 py-2', className)} {...props} />
}

/** The native date picker, sized like every other control. */
export function DateField({ className, ...props }: InputHTMLAttributes<HTMLInputElement>) {
  return <TextField type="date" className={className} {...props} />
}

export function Select({ className, wrapperClassName, children, ...props }: SelectHTMLAttributes<HTMLSelectElement> & { wrapperClassName?: string }) {
  return (
    <span className={cn('relative block min-w-0', wrapperClassName)}>
      <select className={cn(controlStyles, 'h-control appearance-none truncate pr-8 read-only:bg-field read-only:text-ink', className)} {...props}>
        {children}
      </select>
      <ChevronDown aria-hidden="true" className="pointer-events-none absolute top-1/2 right-2.5 size-3.5 -translate-y-1/2 text-muted" />
    </span>
  )
}

export function Checkbox({ label, hint, className, ...props }: InputHTMLAttributes<HTMLInputElement> & { label: ReactNode; hint?: ReactNode }) {
  return (
    <label className={cn('flex items-start gap-2.5 text-sm', props.disabled && 'opacity-60', className)}>
      <input type="checkbox" className="mt-0.5" {...props} />
      <span className="min-w-0">
        <span className="block">{label}</span>
        {hint ? <span className="block text-xs text-muted">{hint}</span> : null}
      </span>
    </label>
  )
}

/** An on/off setting. It is a checkbox underneath, so forms and keyboards treat it as one. */
export function Switch({ label, className, ...props }: InputHTMLAttributes<HTMLInputElement> & { label: ReactNode }) {
  return (
    <label className={cn('flex items-center gap-2.5 text-sm', props.disabled && 'opacity-60', className)}>
      <span className="relative inline-flex h-5 w-9 shrink-0">
        <input type="checkbox" role="switch" className="peer absolute inset-0 z-10 !h-full !w-full opacity-0" {...props} />
        <span aria-hidden="true" className="absolute inset-0 rounded-full bg-line-strong transition-colors peer-checked:bg-primary peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-focus" />
        <span aria-hidden="true" className="absolute top-0.5 left-0.5 size-4 rounded-full bg-white shadow transition-transform peer-checked:translate-x-4" />
      </span>
      <span className="min-w-0">{label}</span>
    </label>
  )
}

export function FieldError({ children }: { children?: ReactNode }) {
  if (!children) return null
  return <span role="alert" className="mt-1 block text-xs font-normal text-danger">{children}</span>
}

/**
 * Label, control, help and error in one `<label>`. The required marker is visual only, so the
 * control keeps the plain label as its accessible name; pass `required` to the control too.
 */
export function Field({ label, required, help, error, className, children }: {
  label: ReactNode
  required?: boolean
  help?: ReactNode
  error?: ReactNode
  className?: string
  children: ReactNode
}) {
  return (
    <label className={cn('block min-w-0 text-xs font-semibold', className)}>
      <span>{label}{required ? <span aria-hidden="true" className="required-mark" /> : null}</span>
      <span className="mt-1.5 block font-normal">{children}</span>
      {help ? <span className="mt-1 block text-xs font-normal text-muted">{help}</span> : null}
      <FieldError>{error}</FieldError>
    </label>
  )
}

/* --------------------------------------------------------------- Surfaces */

export const cardStyles = 'min-w-0 rounded-card border border-line bg-surface shadow-card'

export function SectionHeader({ title, note, action, className }: { title: ReactNode; note?: ReactNode; action?: ReactNode; className?: string }) {
  return (
    <header className={cn('flex flex-wrap items-center justify-between gap-x-3 gap-y-1', className)}>
      <div className="min-w-0">
        <h2 className="text-base font-semibold text-balance">{title}</h2>
        {note ? <p className="text-xs text-muted">{note}</p> : null}
      </div>
      {action ? <div className="flex flex-wrap items-center gap-2">{action}</div> : null}
    </header>
  )
}

/** The content card every screen is built from. */
export function Card({ title, note, action, className, id, children }: { title?: ReactNode; note?: ReactNode; action?: ReactNode; className?: string; id?: string; children: ReactNode }) {
  return (
    <section id={id} className={cn(cardStyles, 'p-4', className)}>
      {title ? <SectionHeader title={title} note={note} action={action} className="mb-3" /> : null}
      {children}
    </section>
  )
}

/** Label and value rows. */
export function DescriptionList({ children, className }: { children: ReactNode; className?: string }) {
  return <dl className={cn('divide-y divide-line text-sm', className)}>{children}</dl>
}

export function DescriptionRow({ label, children, title, testId }: { label: ReactNode; children: ReactNode; title?: string; testId?: string }) {
  return (
    <div className="flex items-start justify-between gap-4 py-2 first:pt-0 last:pb-0" title={title}>
      <dt className="shrink-0 text-muted">{label}</dt>
      <dd className="min-w-0 text-right font-medium break-words" data-testid={testId}>{children}</dd>
    </div>
  )
}

/* ----------------------------------------------------------------- Status */

export type Tone = 'neutral' | 'ok' | 'warn' | 'bad' | 'info'

const toneStyles: Record<Tone, string> = {
  neutral: 'bg-subtle text-muted ring-line-strong',
  ok: 'bg-success-soft text-success ring-success/25',
  warn: 'bg-warning-soft text-warning ring-warning/25',
  bad: 'bg-danger-soft text-danger ring-danger/25',
  info: 'bg-info-soft text-info ring-info/25',
}

export function Badge({ children, tone = 'neutral' }: { children: ReactNode; tone?: Tone }) {
  return <span className={cn('inline-flex items-center rounded-full px-2 py-0.5 text-2xs font-semibold whitespace-nowrap ring-1 ring-inset', toneStyles[tone])}>{children}</span>
}

/** A badge with a status dot, for the state of a record. */
export function StatusBadge({ children, tone = 'neutral' }: { children: ReactNode; tone?: Tone }) {
  return (
    <Badge tone={tone}>
      <span aria-hidden="true" className="mr-1.5 inline-block size-1.5 rounded-full bg-current" />
      {children}
    </Badge>
  )
}

const alertIcons = { info: Info, ok: CheckCircle2, warn: AlertTriangle, bad: XCircle, neutral: Info }

/** An inline message. A failure is announced as an alert, everything else as a status. */
export function Alert({ tone = 'info', title, action, role, className, testId, children }: {
  tone?: Tone
  title?: ReactNode
  action?: ReactNode
  role?: 'alert' | 'status' | 'note'
  className?: string
  testId?: string
  children?: ReactNode
}) {
  const Icon = alertIcons[tone]
  return (
    <div
      role={role ?? (tone === 'bad' ? 'alert' : tone === 'ok' ? 'status' : undefined)}
      data-testid={testId}
      className={cn('flex items-start gap-2.5 rounded-card border px-3.5 py-2.5 text-sm', tone === 'neutral' ? 'border-line bg-surface' : cn('border-current/20', toneStyles[tone].replace(/ring-\S+/, '')), className)}
    >
      <Icon aria-hidden="true" className={cn('mt-0.5 size-4 shrink-0', tone === 'neutral' && 'text-muted')} />
      <div className="min-w-0 flex-1 text-ink">
        {title ? <p className="font-semibold">{title}</p> : null}
        {children}
      </div>
      {action}
    </div>
  )
}

/* ----------------------------------------------------- Loading and absence */

export function Skeleton({ className }: { className?: string }) {
  return <div className={cn('animate-pulse rounded-control bg-line/70', className)} />
}

/** A placeholder shaped like the table or card that is loading. */
export function LoadingState({ rows = 5, label, className }: { rows?: number; label?: string; className?: string }) {
  return (
    <div className={cn('space-y-2 p-4', className)} role="status">
      <span className="sr-only">{label ?? 'Loading'}</span>
      {Array.from({ length: rows }, (_, index) => <Skeleton key={index} className="h-8" />)}
    </div>
  )
}

export function EmptyState({ title, body, action, testId, compact }: { title: ReactNode; body?: ReactNode; action?: ReactNode; testId?: string; compact?: boolean }) {
  return (
    <div className={cn('flex flex-col items-center px-4 text-center', compact ? 'py-6' : 'py-10')} data-testid={testId}>
      <span aria-hidden="true" className="mb-2.5 grid size-10 place-items-center rounded-full bg-subtle text-muted ring-1 ring-line ring-inset">
        <Inbox className="size-[18px]" />
      </span>
      <p className="text-sm font-semibold">{title}</p>
      {body ? <p className="mt-1 max-w-sm text-xs text-muted">{body}</p> : null}
      {action ? <div className="mt-3">{action}</div> : null}
    </div>
  )
}

export function ErrorState({ message, onRetry, retryLabel }: { message: string; onRetry?: () => void; retryLabel: string }) {
  return (
    <Alert
      tone="bad"
      action={onRetry ? <Button size="sm" tone="secondary" onClick={onRetry} type="button">{retryLabel}</Button> : undefined}
    >
      <p>{message}</p>
    </Alert>
  )
}
