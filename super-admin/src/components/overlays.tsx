import * as Dialog from '@radix-ui/react-dialog'
import * as Menu from '@radix-ui/react-dropdown-menu'
import { MoreHorizontal, X } from 'lucide-react'
import { useRef, type FormEvent, type ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { Button } from '@/components/ui'
import { cn } from '@/lib/cn'

const widths = { sm: 'max-w-md', md: 'max-w-xl', lg: 'max-w-3xl' }

/** These dialogs have no Radix trigger, so remember who opened one and give the focus back. */
function useReturnFocus() {
  const opener = useRef<HTMLElement | null>(null)
  return {
    onOpenAutoFocus: () => { opener.current = document.activeElement as HTMLElement | null },
    onCloseAutoFocus: (event: Event) => {
      if (!opener.current?.isConnected) return
      event.preventDefault()
      opener.current.focus()
    },
  }
}

/**
 * The one dialog. Header and actions stay in view while a long body scrolls. While `locked`
 * (a request is in flight) Escape, the backdrop and the close button do nothing.
 * Give `onSubmit` to make the dialog a form.
 */
export function Modal({ title, description, size = 'sm', locked, footer, onClose, onSubmit, testId, children }: {
  title: ReactNode
  description?: ReactNode
  size?: keyof typeof widths
  locked?: boolean
  footer: ReactNode
  onClose: () => void
  onSubmit?: (event: FormEvent<HTMLFormElement>) => void
  testId?: string
  children?: ReactNode
}) {
  const { t } = useTranslation()
  const focus = useReturnFocus()
  // Typed as a form; a plain dialog renders a div and receives no form props.
  const Body = (onSubmit ? 'form' : 'div') as 'form'
  return (
    <Dialog.Root open onOpenChange={(open) => { if (!open && !locked) onClose() }}>
      <Dialog.Portal>
        <Dialog.Overlay className="fixed inset-0 z-(--z-modal) animate-overlay-in bg-overlay" />
        <div className="pointer-events-none fixed inset-0 z-(--z-modal) flex items-end justify-center p-3 sm:items-center sm:p-6">
          <Dialog.Content
            {...focus}
            data-testid={testId}
            {...(description ? {} : { 'aria-describedby': undefined })}
            className={cn('pointer-events-auto flex max-h-full w-full animate-dialog-in flex-col overflow-hidden rounded-card border border-line bg-surface text-ink shadow-overlay', widths[size])}
          >
            <Body className="flex min-h-0 flex-col" {...(onSubmit ? { onSubmit, noValidate: true } : {})}>
              <header className="flex items-start justify-between gap-3 border-b border-line px-5 py-3.5">
                <div className="min-w-0">
                  <Dialog.Title className="text-lg font-semibold">{title}</Dialog.Title>
                  {description ? <Dialog.Description className="mt-1 text-sm text-muted">{description}</Dialog.Description> : null}
                </div>
                <Dialog.Close asChild>
                  <button type="button" aria-label={t('common.close')} disabled={locked} className="-mr-1.5 grid size-8 shrink-0 place-items-center rounded-control text-muted enabled:hover:bg-hover enabled:hover:text-ink disabled:opacity-40">
                    <X aria-hidden="true" className="size-4" />
                  </button>
                </Dialog.Close>
              </header>
              {children ? <div className="min-h-0 overflow-y-auto px-5 py-4">{children}</div> : null}
              <footer className="flex flex-wrap items-center justify-end gap-2 border-t border-line bg-subtle px-5 py-3">{footer}</footer>
            </Body>
          </Dialog.Content>
        </div>
      </Dialog.Portal>
    </Dialog.Root>
  )
}

/** A side panel, used for the navigation on narrow screens. */
export function Drawer({ open, label, onClose, className, testId, children }: {
  open: boolean
  label: string
  onClose: () => void
  className?: string
  testId?: string
  children: ReactNode
}) {
  const focus = useReturnFocus()
  return (
    <Dialog.Root open={open} onOpenChange={(next) => { if (!next) onClose() }}>
      <Dialog.Portal>
        <Dialog.Overlay className="fixed inset-0 z-(--z-drawer) animate-overlay-in bg-overlay" />
        <Dialog.Content {...focus} data-testid={testId} aria-describedby={undefined} className={cn('fixed inset-y-0 left-0 z-(--z-drawer) flex animate-drawer-in flex-col', className)}>
          <Dialog.Title className="sr-only">{label}</Dialog.Title>
          {children}
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  )
}

export function ConfirmDialog({ open, title, body, confirmLabel, cancelLabel, pending = false, danger = false, onConfirm, onClose }: {
  open: boolean
  title: string
  body: string
  confirmLabel: string
  cancelLabel: string
  pending?: boolean
  danger?: boolean
  onConfirm: () => void
  onClose: () => void
}) {
  if (!open) return null
  return (
    <Modal
      title={title}
      description={body}
      locked={pending}
      onClose={onClose}
      footer={(
        <>
          <Button type="button" tone="secondary" onClick={onClose} disabled={pending}>{cancelLabel}</Button>
          <Button type="button" tone={danger ? 'danger' : 'primary'} onClick={onConfirm} loading={pending}>{confirmLabel}</Button>
        </>
      )}
    />
  )
}

export type MenuAction = { label: string; onSelect?: () => void; to?: string; disabled?: boolean; danger?: boolean }

const itemStyles = 'flex cursor-pointer items-center rounded-[6px] px-2.5 py-1.5 outline-none data-[disabled]:cursor-default data-[disabled]:opacity-45 data-[highlighted]:bg-hover'

export function DropdownMenu({ trigger, items, header }: { trigger: ReactNode; items: MenuAction[]; header?: ReactNode }) {
  return (
    // Non-modal: a menu item often opens a dialog, and two modal layers would fight over focus.
    <Menu.Root modal={false}>
      <Menu.Trigger asChild>{trigger}</Menu.Trigger>
      <Menu.Portal>
        <Menu.Content align="end" sideOffset={4} className="z-(--z-popover) min-w-44 rounded-control border border-line bg-surface p-1 text-sm text-ink shadow-overlay">
          {header ? <div className="mb-1 border-b border-line px-2.5 py-2">{header}</div> : null}
          {items.map((item) => (
            <Menu.Item key={item.label} disabled={item.disabled} onSelect={item.onSelect} asChild={Boolean(item.to)} className={cn(itemStyles, item.danger && 'text-danger')}>
              {item.to ? <Link to={item.to}>{item.label}</Link> : item.label}
            </Menu.Item>
          ))}
        </Menu.Content>
      </Menu.Portal>
    </Menu.Root>
  )
}

/** The "…" menu at the end of a table row. */
export function RowMenu({ label, items }: { label: string; items: MenuAction[] }) {
  return (
    <DropdownMenu
      items={items}
      trigger={(
        <button type="button" aria-label={label} className="inline-flex size-8 items-center justify-center rounded-control text-muted hover:bg-hover hover:text-ink data-[state=open]:bg-hover">
          <MoreHorizontal aria-hidden="true" className="size-4" />
        </button>
      )}
    />
  )
}
