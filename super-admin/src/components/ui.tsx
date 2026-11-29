import { Slot } from '@radix-ui/react-slot'
import { cva, type VariantProps } from 'class-variance-authority'
import truckIcon from '@/assets/icons/truck.webp'
import { cn } from '@/lib/cn'
import type { ButtonHTMLAttributes, InputHTMLAttributes, ReactNode } from 'react'

const buttonStyles = cva(
  'inline-flex items-center justify-center gap-2 rounded-[9px] px-4 py-2 text-[13px] font-semibold transition disabled:cursor-not-allowed disabled:opacity-50',
  {
    variants: {
      tone: {
        primary: 'bg-primary text-white hover:bg-[#0e56cc]',
        ghost: 'bg-transparent text-[var(--ink)] hover:bg-black/5 dark:hover:bg-white/10',
        danger: 'bg-danger text-white hover:bg-[#b91c1c]',
      },
    },
    defaultVariants: { tone: 'primary' },
  },
)

export function Button({
  tone,
  className,
  asChild,
  ...props
}: ButtonHTMLAttributes<HTMLButtonElement> & VariantProps<typeof buttonStyles> & { asChild?: boolean }) {
  const Comp = asChild ? Slot : 'button'
  return <Comp className={cn(buttonStyles({ tone }), className)} {...props} />
}

export function TextField({ className, ...props }: InputHTMLAttributes<HTMLInputElement>) {
  return (
    <input
      className={cn(
        'w-full rounded-[8px] border border-[var(--line)] bg-[var(--field)] px-3 py-2 text-[13px] text-[var(--ink)] placeholder:text-[var(--muted)] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#38bdf8] disabled:cursor-not-allowed disabled:opacity-60',
        className,
      )}
      {...props}
    />
  )
}

export function FieldError({ children }: { children?: ReactNode }) {
  if (!children) return null
  return <p className="text-sm text-[var(--danger)]">{children}</p>
}

export function Card({ title, children, action }: { title?: string; children: ReactNode; action?: ReactNode }) {
  return (
    <section className="rounded-[15px] border border-[var(--line)] bg-[var(--surface)] p-5 shadow-[0_3px_12px_#142c4a08]">
      {title ? (
        <header className="mb-3 flex items-center justify-between gap-3">
          <h2 className="text-[16px] font-bold tracking-[-0.25px]">{title}</h2>
          {action}
        </header>
      ) : null}
      {children}
    </section>
  )
}

export function Badge({ children, tone = 'neutral' }: { children: ReactNode; tone?: 'neutral' | 'ok' | 'warn' | 'bad' }) {
  const tones = {
    neutral: 'bg-[#e8f1fc] text-[#101e34] dark:bg-[#23405f] dark:text-white',
    ok: 'bg-[#d1fae5] text-[#065f46]',
    warn: 'bg-[#fef3c7] text-[#92400e]',
    bad: 'bg-[#fee2e2] text-[#991b1b]',
  }
  return <span className={cn('inline-flex rounded-full px-2 py-0.5 text-xs font-semibold', tones[tone])}>{children}</span>
}

export function Skeleton({ className }: { className?: string }) {
  return <div className={cn('animate-pulse rounded-md bg-[var(--line)]', className)} />
}

export function ConfirmDialog({
  open,
  title,
  body,
  confirmLabel,
  cancelLabel,
  pending = false,
  onConfirm,
  onClose,
}: {
  open: boolean
  title: string
  body: string
  confirmLabel: string
  cancelLabel: string
  pending?: boolean
  onConfirm: () => void
  onClose: () => void
}) {
  if (!open) return null
  return (
    <div className="fixed inset-0 z-50 flex items-end justify-center bg-black/40 p-4 sm:items-center" role="presentation">
      <div
        role="dialog"
        aria-modal="true"
        aria-labelledby="confirm-title"
        className="w-full max-w-md rounded-[15px] bg-[var(--surface)] p-5 shadow-lg"
        onKeyDown={(event) => {
          if (event.key === 'Escape') onClose()
        }}
      >
        <h2 id="confirm-title" className="text-[22px] font-semibold tracking-[-0.5px]">{title}</h2>
        <p className="mt-2 text-sm text-[var(--muted)]">{body}</p>
        <div className="mt-4 flex justify-end gap-2">
          <Button type="button" tone="ghost" onClick={onClose} disabled={pending}>{cancelLabel}</Button>
          <Button type="button" onClick={onConfirm} disabled={pending}>{confirmLabel}</Button>
        </div>
      </div>
    </div>
  )
}

export function EmptyState({ title, body }: { title: string; body?: string }) {
  return (
    <div className="rounded-[15px] border border-dashed border-[var(--line)] p-8 text-center">
      <img src={truckIcon} alt="" className="mx-auto mb-3 h-16 w-16" />
      <p className="font-semibold">{title}</p>
      {body ? <p className="mt-1 text-sm text-[var(--muted)]">{body}</p> : null}
    </div>
  )
}

export function ErrorState({ message, onRetry, retryLabel }: { message: string; onRetry?: () => void; retryLabel: string }) {
  return (
    <div role="alert" className="rounded-[15px] border border-danger/40 bg-[var(--surface)] p-5">
      <p>{message}</p>
      {onRetry ? (
        <Button className="mt-3" tone="ghost" onClick={onRetry} type="button">
          {retryLabel}
        </Button>
      ) : null}
    </div>
  )
}
