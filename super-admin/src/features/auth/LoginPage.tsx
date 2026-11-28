import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation } from '@tanstack/react-query'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { useNavigate } from 'react-router'
import { z } from 'zod'
import { ApiRequestError } from '@/api/errors'
import { login, logout } from '@/api/session'
import { AuthPanel } from '@/features/auth/AuthPanel'
import { Button, FieldError, TextField } from '@/components/ui'
import { useUi, type LocaleChoice, type ThemeChoice } from '@/state/ui'

import { endSession, startSession, useSessionLock } from '@/features/auth/sessionBoundary'

const schema = z.object({
  login: z.string().min(1),
  password: z.string().min(1),
})

type FormValues = z.infer<typeof schema>

export function LoginPage() {
  const { t, i18n } = useTranslation()
  const navigate = useNavigate()
  const lock = useSessionLock((state) => state.lock)
  const { theme, setTheme, setLocale } = useUi()
  const form = useForm<FormValues>({ resolver: zodResolver(schema), defaultValues: { login: '', password: '' } })
  const mutation = useMutation({
    mutationFn: (values: FormValues) => login(values.login, values.password),
    onSuccess: async (data) => {
      startSession()
      await navigate(data.mfa_required ? '/mfa' : '/')
    },
  })

  const error = mutation.error instanceof ApiRequestError ? mutation.error : null

  if (lock === 'signing-out' || lock === 'logout-failed') {
    return (
      <AuthPanel>
        {lock === 'logout-failed' ? <>
          <p role="alert">{t('auth.logoutFailed')}</p>
          <Button type="button" onClick={() => void endSession(logout)}>{t('common.retry')}</Button>
        </> : <p role="status">{t('common.loading')}</p>}
      </AuthPanel>
    )
  }

  return (
    <AuthPanel>
        <form onSubmit={form.handleSubmit((values) => mutation.mutate(values))} noValidate>
          <p className="text-xs font-semibold tracking-[0.14em] text-primary uppercase">{t('auth.secureEyebrow')}</p>
          <h1 className="mt-2 text-4xl font-semibold tracking-tight text-[var(--ink)]">{t('auth.title')}</h1>
          {i18n.language.startsWith('en') ? <p lang="gu" className="mt-2 text-sm text-[var(--muted)]">{t('auth.localLine')}</p> : null}
          <p className="mt-1 text-sm text-[var(--muted)]">{t('auth.subtitle')}</p>
          <label className="mt-8 block text-sm font-medium">
            {t('auth.login')}
            <TextField className="mt-2 py-3" autoComplete="username" {...form.register('login')} />
            <FieldError>{form.formState.errors.login ? t('errors.codes.validation_failed') : error?.fieldErrors.login?.[0]}</FieldError>
          </label>
          <label className="mt-4 block text-sm font-medium">
            {t('auth.password')}
            <TextField className="mt-2 py-3" type="password" autoComplete="current-password" {...form.register('password')} />
          </label>
          {error && !error.fieldErrors.login ? <FieldError>{t(`errors.codes.${error.code}`, { defaultValue: error.message })}</FieldError> : null}
          <div className="mt-4 flex items-center justify-between gap-3 text-sm">
            <label className="inline-flex items-center gap-2 text-[var(--muted)]" title={t('auth.rememberOff')}>
              <input type="checkbox" disabled />
              {t('auth.remember')}
            </label>
            <button type="button" disabled className="text-[var(--muted)]" title={t('auth.forgotOff')}>{t('auth.forgot')}</button>
          </div>
          <Button className="mt-6 h-11 w-full" type="submit" disabled={mutation.isPending}>
            {mutation.isPending ? t('auth.submitting') : t('auth.submit')}
          </Button>
          <div className="mt-6 flex gap-2 text-sm">
            <select data-testid="language-switch" aria-label={t('common.language')} value={i18n.language} onChange={(event) => { const locale = event.target.value as LocaleChoice; setLocale(locale); void i18n.changeLanguage(locale) }} className="rounded-full border border-[var(--line)] bg-[var(--surface)] px-3 py-1">
              <option value="en">EN</option>
              <option value="hi">HI</option>
              <option value="gu">GU</option>
            </select>
            <select data-testid="theme-switch" aria-label={t('common.theme')} value={theme} onChange={(event) => setTheme(event.target.value as ThemeChoice)} className="rounded-full border border-[var(--line)] bg-[var(--surface)] px-3 py-1">
              <option value="light">{t('common.light')}</option>
              <option value="dark">{t('common.dark')}</option>
              <option value="system">{t('common.system')}</option>
            </select>
          </div>
        </form>
    </AuthPanel>
  )
}
