import { useTranslation } from 'react-i18next'
import { Link, useLocation } from 'react-router'
import { Lock } from 'lucide-react'
import shield from '@/assets/icons/shield.webp'
import { PlatformPageHeader } from '@/components/platform'
import { FeatureAvailability } from '@/components/FeatureAvailability'
import { Button } from '@/components/ui'

const blockedCopy: Record<string, { screen: string; body: string }> = {
  '/blocked/fastag-providers': { screen: 'SA22-01 / SA22-02', body: 'blocked.noRoute' },
  '/blocked/support-access': { screen: 'SA22-06 / SA22-07', body: 'blocked.noRoute' },
  '/blocked/integration-health': { screen: 'SA22-05', body: 'blocked.noRoute' },
  '/blocked/gps-retention': { screen: 'SA22-09', body: 'blocked.noRoute' },
  '/blocked/payment-providers': { screen: 'SA22-10', body: 'blocked.noRoute' },
}

export function BlockedPage() {
  const { t } = useTranslation()
  const { pathname } = useLocation()
  const item = blockedCopy[pathname] ?? { screen: '', body: 'blocked.noRoute' }
  return (
    <section className="rounded-[15px] border border-[var(--line)] bg-[var(--surface)] p-6 shadow-[0_3px_12px_#142c4a08]">
      <img src={shield} alt="" className="mb-3 h-14 w-14" />
      <PlatformPageHeader eyebrow={t('companies.eyebrow')} title={t('blocked.title')} description={item.screen} />
      <p className="mt-3">{t(item.body)}</p>
      <div className="mt-4 flex flex-wrap gap-2">
        <FeatureAvailability kind="synthetic" />
        <FeatureAvailability kind="planned" />
      </div>
      <p className="mt-3 text-sm">{t('blocked.liveOff')}</p>
      <Button className="mt-4" type="button" disabled>
        {t('nav.blocked')}
      </Button>
    </section>
  )
}

export function DeferredPage() {
  const { t } = useTranslation()
  return (
    <section className="rounded-[15px] border border-[var(--line)] bg-[var(--surface)] p-6 shadow-[0_3px_12px_#142c4a08]">
      <PlatformPageHeader eyebrow={t('dashboard.eyebrow')} title={t('blocked.title')} description={t('blocked.phase8')} />
      <Button className="mt-4" type="button" disabled>
        {t('nav.later')}
      </Button>
    </section>
  )
}

export function AccessDeniedPage() {
  const { t } = useTranslation()
  return (
    <main className="grid min-h-screen place-items-center bg-[var(--canvas)] px-4">
      <section className="w-full max-w-lg rounded-[15px] border border-[var(--line)] bg-[var(--surface)] p-8 text-center shadow-[0_3px_12px_#142c4a08]">
        <span className="mx-auto mb-4 grid h-14 w-14 place-items-center rounded-[16px] bg-[#e8f1fc] text-primary dark:bg-[#23405f]">
          <Lock aria-hidden="true" />
        </span>
        <h1 className="page-title">{t('errors.accessDenied')}</h1>
        <p className="mt-3 text-sm text-[var(--muted)]">{t('errors.accessHelp')}</p>
        <Link className="mt-6 inline-flex rounded-[9px] bg-primary px-4 py-2 text-sm font-semibold text-white" to="/login">{t('errors.accessBack')}</Link>
      </section>
    </main>
  )
}

export function NotFoundPage() {
  const { t } = useTranslation()
  return (
    <section className="mx-auto mt-16 max-w-lg rounded-[15px] border border-[var(--line)] bg-[var(--surface)] p-6 shadow-[0_3px_12px_#142c4a08]">
      <h1 className="page-title">{t('errors.notFound')}</h1>
    </section>
  )
}
