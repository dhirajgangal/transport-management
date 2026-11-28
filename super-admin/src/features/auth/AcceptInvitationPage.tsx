import { useEffect, useRef, useState } from 'react'
import { useMutation, useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link, useLocation, useNavigate } from 'react-router'
import { ApiRequestError } from '@/api/errors'
import { acceptInvitation, inspectInvitation } from '@/api/platformUsers'
import { Button, FieldError, Skeleton, TextField } from '@/components/ui'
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
  const signIn = <Link className="mt-6 inline-block font-semibold text-primary" to="/login">{t('team.accept.signIn')}</Link>

  return (
    <AuthPanel>
      <p className="text-xs font-semibold tracking-[0.14em] text-primary uppercase">{t('auth.secureEyebrow')}</p>
      <h1 className="page-title mt-2 text-[var(--ink)]">{t('team.accept.title')}</h1>
      {accept.isSuccess ? (
        <>
          <p role="status" className="mt-4 text-sm">{t('team.accept.done')}</p>
          {signIn}
        </>
      ) : token === '' ? (
        <>
          <p role="alert" className="mt-4 text-sm">{t('errors.codes.invitation_invalid')}</p>
          {signIn}
        </>
      ) : invitation.isError ? (
        <>
          <p role="alert" className="mt-4 text-sm">{errorText(invitation.error)}</p>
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
          <p className="mt-2 text-sm text-[var(--muted)]">{t('team.accept.help', { name: invitation.data.name, role: t(`roles.${invitation.data.platform_role}`) })}</p>
          <p className="mt-1 text-sm text-[var(--muted)]">{t('team.expires')}: {formatKolkata(invitation.data.expires_at, i18n.language)}</p>
          <label className="mt-6 block text-sm font-medium">{t('team.email')}
            <TextField className="mt-2 py-3" readOnly autoComplete="username" value={invitation.data.email} />
          </label>
          <label className="mt-4 block text-sm font-medium">{t('team.accept.password')}
            <TextField className="mt-2 py-3" type="password" autoComplete="new-password" value={password} onChange={(event) => setPassword(event.target.value)} />
          </label>
          <FieldError>{short ? t('team.accept.short', { count: MINIMUM }) : undefined}</FieldError>
          <label className="mt-4 block text-sm font-medium">{t('team.accept.confirm')}
            <TextField className="mt-2 py-3" type="password" autoComplete="new-password" value={confirmation} onChange={(event) => setConfirmation(event.target.value)} />
          </label>
          <FieldError>{different ? t('team.accept.mismatch') : undefined}</FieldError>
          {accept.isError ? <FieldError>{errorText(accept.error)}</FieldError> : null}
          <p className="mt-3 text-sm text-[var(--muted)]">{t('team.accept.mfaNext')}</p>
          <Button className="mt-6 h-11 w-full" type="submit" disabled={!ready || accept.isPending}>{t('team.accept.submit')}</Button>
        </form>
      )}
    </AuthPanel>
  )
}
