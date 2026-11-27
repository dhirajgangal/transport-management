import type { ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import truck from '@/assets/illustrations/highway-truck.png'

export function AuthPanel({ children }: { children: ReactNode }) {
  const { t } = useTranslation()
  return (
    <div className="grid min-h-screen bg-[var(--canvas)] lg:h-screen lg:grid-cols-2 lg:overflow-hidden">
      <section className="relative hidden h-screen flex-col justify-between overflow-hidden bg-[linear-gradient(165deg,#0b3f9a_0%,#1264e8_48%,#0a2f78_100%)] p-10 text-white lg:flex">
        <div className="flex items-center gap-3">
          <span className="grid h-11 w-11 place-items-center rounded-[12px] bg-white/15">
            <svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" strokeWidth="1.8">
              <path d="M3 7h11v8H3zM14 10h4l3 3v2h-7z" />
              <circle cx="7" cy="17.5" r="1.6" fill="currentColor" stroke="none" />
              <circle cx="17" cy="17.5" r="1.6" fill="currentColor" stroke="none" />
            </svg>
          </span>
          <div>
            <div className="text-2xl leading-none font-semibold">Transport<span className="text-[#9ad7ff]">Pro</span></div>
            <div className="mt-1 text-[11px] tracking-[0.16em] text-[#d6e8ff] uppercase">{t('common.superAdmin')}</div>
          </div>
        </div>
        <div className="max-w-lg">
          <p className="text-xs tracking-[0.18em] text-[#d6e8ff] uppercase">{t('auth.heroEyebrow')}</p>
          <h2 className="mt-4 text-4xl leading-tight font-semibold">{t('auth.heroTitle')}</h2>
          <p className="mt-4 max-w-md text-base text-[#e7f1ff]">{t('auth.heroBody')}</p>
        </div>
        <img src={truck} alt="" className="mx-auto max-h-64 w-full max-w-lg object-contain" />
        <p className="text-sm text-[#d6e8ff]">{t('auth.heroPoints')}</p>
      </section>
      <div className="flex min-w-0 items-center justify-center px-6 py-10">
        <div className="w-full max-w-md">{children}</div>
      </div>
    </div>
  )
}
