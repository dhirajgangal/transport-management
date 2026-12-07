import { useTranslation } from 'react-i18next'
import { Link, useLocation, useNavigate } from 'react-router'
import { ArrowLeft, LayoutDashboard, Lock, SearchX, type LucideIcon } from 'lucide-react'
import type { ReactNode } from 'react'
import { PageHeader } from '@/components/platform'
import { FeatureAvailability } from '@/components/FeatureAvailability'
import { Button, Card, StatusBadge } from '@/components/ui'

const blockedCopy: Record<string, { body: string }> = {
  '/blocked/fastag-providers': { body: 'blocked.noRoute' },
  '/blocked/support-access': { body: 'blocked.noRoute' },
  '/blocked/integration-health': { body: 'blocked.noRoute' },
  '/blocked/gps-retention': { body: 'blocked.noRoute' },
  '/blocked/payment-providers': { body: 'blocked.noRoute' },
}

function HomeLink() {
  const { t } = useTranslation()
  return <Button asChild><Link to="/"><LayoutDashboard aria-hidden="true" className="size-4" />{t('errors.goHome')}</Link></Button>
}

function BackButton() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  return <Button type="button" tone="secondary" onClick={() => void navigate(-1)}><ArrowLeft aria-hidden="true" className="size-4" />{t('errors.goBack')}</Button>
}

export function BlockedPage() {
  const { t } = useTranslation()
  const { pathname } = useLocation()
  const item = blockedCopy[pathname] ?? { body: 'blocked.noRoute' }
  return (
    <div>
      <PageHeader title={t('blocked.title')} badge={<StatusBadge tone="warn">{t('nav.blocked')}</StatusBadge>} />
      <Card>
        <p className="text-sm">{t(item.body)}</p>
        <div className="mt-3 flex flex-wrap gap-2">
          <FeatureAvailability kind="synthetic" />
          <FeatureAvailability kind="planned" />
        </div>
        <p className="mt-3 text-sm text-muted">{t('blocked.liveOff')}</p>
        <div className="mt-4 flex flex-wrap gap-2"><HomeLink /><BackButton /></div>
      </Card>
    </div>
  )
}

export function DeferredPage() {
  const { t } = useTranslation()
  return (
    <div>
      <PageHeader title={t('blocked.title')} badge={<StatusBadge tone="neutral">{t('nav.later')}</StatusBadge>} />
      <Card>
        <p className="text-sm text-muted">{t('blocked.phase8')}</p>
        <div className="mt-4 flex flex-wrap gap-2"><HomeLink /><BackButton /></div>
      </Card>
    </div>
  )
}

function StandalonePage({ icon: Icon, title, help, children }: { icon: LucideIcon; title: string; help: string; children: ReactNode }) {
  return (
    <main className="grid min-h-screen place-items-center bg-canvas px-4">
      <Card className="w-full max-w-md p-8 text-center">
        <span className="mx-auto mb-3 grid size-12 place-items-center rounded-full bg-info-soft text-info">
          <Icon aria-hidden="true" className="size-5" />
        </span>
        <h1 className="text-title font-bold">{title}</h1>
        <p className="mt-2 text-sm text-muted">{help}</p>
        <div className="mt-5 flex flex-wrap justify-center gap-2">{children}</div>
      </Card>
    </main>
  )
}

export function AccessDeniedPage() {
  const { t } = useTranslation()
  return (
    <StandalonePage icon={Lock} title={t('errors.accessDenied')} help={t('errors.accessHelp')}>
      <Button asChild><Link to="/login">{t('errors.accessBack')}</Link></Button>
      <BackButton />
    </StandalonePage>
  )
}

export function NotFoundPage() {
  const { t } = useTranslation()
  return (
    <StandalonePage icon={SearchX} title={t('errors.notFound')} help={t('errors.notFoundHelp')}>
      <HomeLink />
      <BackButton />
    </StandalonePage>
  )
}
