import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation } from '@tanstack/react-query'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { useNavigate } from 'react-router'
import { z } from 'zod'
import { ApiRequestError } from '@/api/errors'
import { login, logout } from '@/api/session'
import { AuthPanel } from '@/features/auth/AuthPanel'
import { Alert, Button, Field, Select, TextField } from '@/components/ui'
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
          <Alert tone="bad" className="mb-3">{t('auth.logoutFailed')}</Alert>
          <Button type="button" onClick={() => void endSession(logout)}>{t('common.retry')}</Button>
        </> : <p role="status">{t('common.loading')}</p>}
      </AuthPanel>
    )
  }

  return (
    <AuthPanel>
      <form onSubmit={form.handleSubmit((values) => mutation.mutate(values))} noValidate>
        <p className="text-2xs font-semibold tracking-[0.14em] text-link uppercase">{t('auth.secureEyebrow')}</p>
        <h1 className="mt-1.5 text-title font-bold">{t('auth.title')}</h1>
        <p className="text-sm text-muted">{t('auth.subtitle')}</p>
        <Field label={t('auth.login')} className="mt-6" error={form.formState.errors.login ? t('errors.codes.validation_failed') : error?.fieldErrors.login?.[0]}>
          <TextField className="h-control-lg" autoComplete="username" {...form.register('login')} />
        </Field>
        <Field label={t('auth.password')} className="mt-3">
          <TextField className="h-control-lg" type="password" autoComplete="current-password" {...form.register('password')} />
        </Field>
        {error && !error.fieldErrors.login ? <Alert tone="bad" className="mt-3">{t(`errors.codes.${error.code}`, { defaultValue: error.message })}</Alert> : null}
        <Button className="mt-5 w-full" size="lg" type="submit" loading={mutation.isPending}>
          {mutation.isPending ? t('auth.submitting') : t('auth.submit')}
        </Button>
        <div className="mt-6 flex gap-2">
          <Select data-testid="language-switch" aria-label={t('common.language')} wrapperClassName="w-20" value={i18n.language} onChange={(event) => { const locale = event.target.value as LocaleChoice; setLocale(locale); void i18n.changeLanguage(locale) }}>
            <option value="en">EN</option>
            <option value="hi">HI</option>
            <option value="gu">GU</option>
          </Select>
          <Select data-testid="theme-switch" aria-label={t('common.theme')} wrapperClassName="w-32" value={theme} onChange={(event) => setTheme(event.target.value as ThemeChoice)}>
            <option value="light">{t('common.light')}</option>
            <option value="dark">{t('common.dark')}</option>
            <option value="system">{t('common.system')}</option>
          </Select>
        </div>
      </form>
    </AuthPanel>
  )
}
