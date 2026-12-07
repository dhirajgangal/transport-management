import type { ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { Brand } from '@/components/Brand'
import truck from '@/assets/illustrations/highway-truck.png'

export function AuthPanel({ children }: { children: ReactNode }) {
  const { t } = useTranslation()
  return (
    <div className="grid min-h-screen bg-canvas lg:h-screen lg:grid-cols-2 lg:overflow-hidden">
      <section className="relative hidden h-screen flex-col justify-between overflow-hidden brand-hero bg-sidebar p-10 text-white lg:flex">
        <Brand />
        <div className="max-w-lg">
          <p className="text-xs tracking-[0.18em] text-white/75 uppercase">{t('auth.heroEyebrow')}</p>
          <h2 className="mt-4 text-3xl leading-tight font-bold">{t('auth.heroTitle')}</h2>
          <p className="mt-4 max-w-md text-base text-white/85">{t('auth.heroBody')}</p>
        </div>
        <img src={truck} alt="" className="mx-auto max-h-64 w-full max-w-lg object-contain" />
        <p className="text-sm text-white/80">{t('auth.heroPoints')}</p>
      </section>
      <div className="flex min-w-0 items-center justify-center px-6 py-10">
        <div className="w-full max-w-sm">
          <Brand className="mb-8 text-ink lg:hidden" />
          {children}
        </div>
      </div>
    </div>
  )
}
