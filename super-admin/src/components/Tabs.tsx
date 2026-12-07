import type { KeyboardEvent, ReactNode } from 'react'
import { useSearchParams } from 'react-router'
import { cn } from '@/lib/cn'

/** The open tab is kept in the address, so a reload or a shared link lands on it. */
export function Tabs({ label, tabs }: { label: string; tabs: Array<{ id: string; label: string; content: ReactNode }> }) {
  const [params, setParams] = useSearchParams()
  const active = tabs.find((tab) => tab.id === params.get('tab'))?.id ?? tabs[0]?.id

  function select(id: string) {
    setParams((current) => { current.set('tab', id); return current }, { replace: true })
  }

  function onKeyDown(event: KeyboardEvent<HTMLButtonElement>, index: number) {
    const step = event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0
    const next = tabs[(index + step + tabs.length) % tabs.length]
    if (!step || !next) return
    event.preventDefault()
    select(next.id)
    document.getElementById(`tab-${next.id}`)?.focus()
  }

  return (
    <div>
      <div role="tablist" aria-label={label} className="mb-3 flex gap-1 overflow-x-auto border-b border-line">
        {tabs.map((tab, index) => (
          <button
            key={tab.id}
            id={`tab-${tab.id}`}
            type="button"
            role="tab"
            aria-selected={tab.id === active}
            aria-controls={`panel-${tab.id}`}
            tabIndex={tab.id === active ? 0 : -1}
            onClick={() => select(tab.id)}
            onKeyDown={(event) => onKeyDown(event, index)}
            className={cn('-mb-px min-h-control shrink-0 border-b-2 px-3 text-sm font-semibold whitespace-nowrap', tab.id === active ? 'border-primary text-link dark:border-accent' : 'border-transparent text-muted hover:border-line-strong hover:text-ink')}
          >
            {tab.label}
          </button>
        ))}
      </div>
      {tabs.map((tab) => (
        <div key={tab.id} id={`panel-${tab.id}`} role="tabpanel" aria-labelledby={`tab-${tab.id}`} hidden={tab.id !== active} className="space-y-3">
          {tab.content}
        </div>
      ))}
    </div>
  )
}
