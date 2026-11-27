import { useTranslation } from 'react-i18next'
import type { ReactNode } from 'react'
import { cn } from '@/lib/cn'

export const planTabs = ['overview', 'pricing', 'features', 'history', 'preview'] as const
export type PlanTab = (typeof planTabs)[number]

const labels: Record<PlanTab, 'basics' | 'pricing' | 'entitlements' | 'history' | 'preview'> = {
  overview: 'basics',
  pricing: 'pricing',
  features: 'entitlements',
  history: 'history',
  preview: 'preview',
}

export function PlanEditor({
  tab,
  onTab,
  notices,
  actions,
  disabledTabs = [],
  children,
}: {
  tab: PlanTab
  onTab: (tab: PlanTab) => void
  notices: Array<{ tab: PlanTab; message: string }>
  actions?: ReactNode
  disabledTabs?: readonly PlanTab[]
  children: ReactNode
}) {
  const { t } = useTranslation()
  const locked = new Set(disabledTabs)
  const selectable = planTabs.filter((id) => !locked.has(id))

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div
          role="tablist"
          aria-label={t('plans.editorLabel')}
          className="flex min-w-0 flex-wrap gap-2"
          onKeyDown={(event) => {
            if (event.key !== 'ArrowRight' && event.key !== 'ArrowLeft') return
            const index = selectable.indexOf(tab)
            if (index < 0 || selectable.length === 0) return
            event.preventDefault()
            const next = event.key === 'ArrowRight' ? (index + 1) % selectable.length : (index - 1 + selectable.length) % selectable.length
            const target = selectable[next]
            if (target) onTab(target)
          }}
        >
          {locked.has('history') ? <span id="plan-history-locked" className="sr-only">{t('plans.historyEmpty')}</span> : null}
          {planTabs.map((id) => {
            const disabled = locked.has(id)
            return (
              <button
                key={id}
                type="button"
                role="tab"
                id={`plan-tab-${id}`}
                data-testid={`plan-tab-${id}`}
                aria-selected={tab === id}
                aria-controls={`plan-panel-${id}`}
                aria-disabled={disabled || undefined}
                aria-describedby={disabled && id === 'history' ? 'plan-history-locked' : undefined}
                title={disabled ? t('plans.historyEmpty') : undefined}
                disabled={disabled}
                tabIndex={tab === id ? 0 : -1}
                className={cn(
                  'h-9 rounded-full border px-3 text-sm font-medium',
                  tab === id
                    ? 'border-primary bg-primary text-white'
                    : 'border-[var(--line)] bg-[var(--surface)] text-[var(--ink)]',
                  disabled && 'cursor-not-allowed opacity-50',
                )}
                onClick={() => {
                  if (!disabled) onTab(id)
                }}
              >
                {t(`plans.${labels[id]}`)}
              </button>
            )
          })}
        </div>
        {actions ? <div className="flex flex-wrap items-center gap-2">{actions}</div> : null}
      </div>
      {notices.length > 0 ? (
        <div role="alert" className="rounded-[12px] border border-[var(--danger)] bg-[var(--surface)] px-4 py-3 text-sm text-[var(--danger)]">
          <p className="font-semibold">{t('plans.sectionErrors')}</p>
          <ul className="mt-2 space-y-1">
            {notices.map((notice) => (
              <li key={`${notice.tab}-${notice.message}`}>
                <button type="button" className="underline" onClick={() => onTab(notice.tab)}>
                  {notice.message}
                </button>
              </li>
            ))}
          </ul>
        </div>
      ) : null}
      <div role="tabpanel" id={`plan-panel-${tab}`} aria-labelledby={`plan-tab-${tab}`}>
        {children}
      </div>
    </div>
  )
}
