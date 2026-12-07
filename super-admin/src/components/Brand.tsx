import { useTranslation } from 'react-i18next'
import { cn } from '@/lib/cn'

/** The TransportPro mark, used on the navy sidebar and the sign-in panel. */
export function Brand({ collapsed, className }: { collapsed?: boolean; className?: string }) {
  const { t } = useTranslation()
  return (
    <div className={cn('flex items-center gap-2.5', collapsed && 'justify-center', className)}>
      <span className="grid size-9 shrink-0 place-items-center rounded-[10px] bg-linear-to-br from-primary to-accent text-white shadow-sm ring-1 ring-white/25">
        <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" strokeWidth="1.8">
          <path d="M3 7h11v8H3zM14 10h4l3 3v2h-7z" />
          <circle cx="7" cy="17.5" r="1.6" fill="currentColor" stroke="none" />
          <circle cx="17" cy="17.5" r="1.6" fill="currentColor" stroke="none" />
        </svg>
      </span>
      {collapsed ? null : (
        <div className="min-w-0">
          <div className="text-xl leading-none font-bold tracking-tight text-white">Transport<span className="text-sidebar-accent">Pro</span></div>
          <div className="mt-1 text-2xs leading-none tracking-[0.14em] text-sidebar-muted uppercase">{t('common.superAdmin')}</div>
        </div>
      )}
    </div>
  )
}
