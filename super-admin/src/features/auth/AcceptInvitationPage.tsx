import { useEffect, useRef, useState } from 'react'
import { useMutation, useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link, useLocation, useNavigate } from 'react-router'
import { ApiRequestError } from '@/api/errors'
import { acceptInvitation, inspectInvitation } from '@/api/platformUsers'
import { Alert, Button, Field, FieldError, Skeleton, TextField } from '@/components/ui'
import { AuthPanel } from '@/features/auth/AuthPanel'
import { formatKolkata } from '@/lib/datetime'

const MINIMUM = 12

export function AcceptInvitationPage() {
  const { t, i18n } = useTranslation()
  const location = useLocation()
  const navigate = useNavigate()
  // Read once, then removed from the address bar so it does not stay in history.
  const [token] = useState(() => new URLSearchParams(location.hash.slice(1)).get('token') ?? '')
  useEffect(() => {
    if (location.hash) void navigate(location.pathname, { replace: true })
  }, [location.hash, location.pathname, navigate])
  const [password, setPassword] = useState('')
  const [confirmation, setConfirmation] = useState('')
  const busy = useRef(false)
  const invitation = useQuery({
    queryKey: ['platform-invitation-accept'],
    queryFn: ({ signal }) => inspectInvitation(token, signal),
    enabled: token !== '',
    retry: false,
    gcTime: 0,
  })
  const accept = useMutation({
    mutationFn: () => acceptInvitation({ token, password, password_confirmation: confirmation }),
    onSettled: () => { busy.current = false },
  })
  const errorText = (error: unknown) => error instanceof ApiRequestError
    ? t(`errors.codes.${error.code}`, { defaultValue: error.message })
    : t('common.error')
  const short = password !== '' && password.length < MINIMUM
  const different = confirmation !== '' && confirmation !== password
  const ready = password.length >= MINIMUM && confirmation === password
  const signIn = <Link className="mt-4 inline-block text-sm font-semibold text-link hover:underline" to="/login">{t('team.accept.signIn')}</Link>

  return (
    <AuthPanel>
      <p className="text-2xs font-semibold tracking-[0.14em] text-link uppercase">{t('auth.secureEyebrow')}</p>
      <h1 className="mt-1.5 text-title font-bold">{t('team.accept.title')}</h1>
      {accept.isSuccess ? (
        <>
          <Alert tone="ok" className="mt-4">{t('team.accept.done')}</Alert>
          {signIn}
        </>
      ) : token === '' ? (
        <>
          <Alert tone="bad" className="mt-4">{t('errors.codes.invitation_invalid')}</Alert>
          {signIn}
        </>
      ) : invitation.isError ? (
        <>
          <Alert tone="bad" className="mt-4">{errorText(invitation.error)}</Alert>
          {signIn}
        </>
      ) : !invitation.data ? (
        <Skeleton className="mt-6 h-32" />
      ) : (
        <form
          onSubmit={(event) => {
            event.preventDefault()
            if (!ready || busy.current) return
            busy.current = true
            accept.mutate()
          }}
          noValidate
        >
          <p className="mt-2 text-sm text-muted">{t('team.accept.help', { name: invitation.data.name, role: t(`roles.${invitation.data.platform_role}`) })}</p>
          <p className="mt-1 text-sm text-muted">{t('team.expires')}: {formatKolkata(invitation.data.expires_at, i18n.language)}</p>
          <Field label={t('team.email')} className="mt-5">
            <TextField className="h-control-lg" readOnly autoComplete="username" value={invitation.data.email} />
          </Field>
          <Field label={t('team.accept.password')} required className="mt-3">
            <TextField className="h-control-lg" type="password" autoComplete="new-password" value={password} onChange={(event) => setPassword(event.target.value)} />
          </Field>
          <FieldError>{short ? t('team.accept.short', { count: MINIMUM }) : undefined}</FieldError>
          <Field label={t('team.accept.confirm')} required className="mt-3">
            <TextField className="h-control-lg" type="password" autoComplete="new-password" value={confirmation} onChange={(event) => setConfirmation(event.target.value)} />
          </Field>
          <FieldError>{different ? t('team.accept.mismatch') : undefined}</FieldError>
          {accept.isError ? <FieldError>{errorText(accept.error)}</FieldError> : null}
          <p className="mt-3 text-sm text-muted">{t('team.accept.mfaNext')}</p>
          <Button className="mt-5 w-full" size="lg" type="submit" loading={accept.isPending} disabled={!ready}>{t('team.accept.submit')}</Button>
        </form>
      )}
    </AuthPanel>
  )
}
