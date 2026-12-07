import { CheckCircle2, X, XCircle } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { create } from 'zustand'
import { cn } from '@/lib/cn'

type Item = { id: number; message: string; tone: 'ok' | 'bad' }

const useToasts = create<{ items: Item[] }>(() => ({ items: [] }))
const dismiss = (id: number) => useToasts.setState((state) => ({ items: state.items.filter((item) => item.id !== id) }))
let next = 0

/** A short confirmation that does not move the page. Failures that need a decision stay inline. */
export function toast(message: string, tone: Item['tone'] = 'ok') {
  const id = ++next
  useToasts.setState((state) => ({ items: [...state.items.slice(-2), { id, message, tone }] }))
  window.setTimeout(() => dismiss(id), 4000)
}

export function Toaster() {
  const { t } = useTranslation()
  const items = useToasts((state) => state.items)
  return (
    <div aria-live="polite" className="pointer-events-none fixed right-3 bottom-3 z-(--z-toast) flex w-[min(22rem,calc(100%-1.5rem))] flex-col gap-2">
      {items.map((item) => (
        <div key={item.id} className="pointer-events-auto flex animate-dialog-in items-center gap-2.5 rounded-card border border-line bg-surface py-2.5 pr-2 pl-3.5 text-sm shadow-overlay">
          {item.tone === 'ok' ? <CheckCircle2 aria-hidden="true" className="size-4 shrink-0 text-success" /> : <XCircle aria-hidden="true" className={cn('size-4 shrink-0 text-danger')} />}
          <span className="min-w-0 flex-1">{item.message}</span>
          <button type="button" aria-label={t('common.close')} onClick={() => dismiss(item.id)} className="grid size-7 shrink-0 place-items-center rounded-control text-muted hover:bg-hover">
            <X aria-hidden="true" className="size-3.5" />
          </button>
        </div>
      ))}
    </div>
  )
}
