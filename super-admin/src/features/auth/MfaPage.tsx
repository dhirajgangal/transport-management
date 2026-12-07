import { useMutation, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Navigate, useNavigate } from 'react-router'
import { confirmMfa, logout, recoverMfa, setupMfa, verifyMfa } from '@/api/session'
import { AuthPanel } from '@/features/auth/AuthPanel'
import { Button, ErrorState, Field, FieldError, Skeleton, TextField } from '@/components/ui'
import { AuthenticatorSetup, TotpField } from '@/features/auth/AuthenticatorSetup'
import { RecoveryCodes } from '@/features/auth/RecoveryCodes'
import { useSession } from '@/features/auth/session'
import { useApiErrorText } from '@/features/auth/useApiErrorText'

import { endSession, useSessionLock } from '@/features/auth/sessionBoundary'

export function MfaPage() {
  const lock = useSessionLock((state) => state.lock)
  return lock ? <Navigate to="/login" replace /> : <MfaForm />
}

function MfaForm() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const errorText = useApiErrorText()
  const [code, setCode] = useState('')
  const [pending, setPending] = useState<{ secret: string; otpauth_url: string } | null>(null)
  const [codes, setCodes] = useState<string[] | null>(null)
  const [recovering, setRecovering] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const session = useSession()
  const setupNeeded = session.data?.user.mfa_enabled === false

  const enter = async () => {
    await queryClient.invalidateQueries({ queryKey: ['platform-session'] })
    await navigate('/')
  }
  const type = (next: string) => { setCode(next); setError(null) }
  const fail = (reason: unknown) => setError(errorText(reason))

  const verify = useMutation({
    mutationFn: () => (recovering ? recoverMfa(code.trim()) : verifyMfa(code).then(() => undefined)),
    onSuccess: enter,
    onError: fail,
  })

  const setup = useMutation({
    mutationFn: () => setupMfa(),
    gcTime: 0,
    onSuccess: (data) => { setError(null); setCode(''); setPending(data); setup.reset() },
    onError: fail,
  })

  const confirm = useMutation({
    mutationFn: () => confirmMfa(code),
    gcTime: 0,
    onSuccess: (data) => { setPending(null); setCodes(data.recovery_codes); confirm.reset() },
    onError: fail,
  })

  const eyebrow = <p className="text-2xs font-semibold tracking-[0.14em] text-link uppercase">{t('auth.secureEyebrow')}</p>
  // Codes come first: nothing may navigate away before they are acknowledged.
  if (codes) {
    return (
      <AuthPanel>
        {eyebrow}
        <RecoveryCodes codes={codes} onDone={() => { setCodes(null); void enter() }} />
      </AuthPanel>
    )
  }
  if (session.isLoading) return <AuthPanel><Skeleton className="h-40" /></AuthPanel>
  if (session.isError) {
    return <AuthPanel><ErrorState message={errorText(session.error)} retryLabel={t('common.retry')} onRetry={() => void session.refetch()} /></AuthPanel>
  }
  if (!session.data) return <Navigate to="/login" replace />
  if (session.data.mfa_satisfied) return <Navigate to="/" replace />

  const ready = recovering ? code.trim().length >= 16 : code.length === 6
  const busy = verify.isPending || confirm.isPending
  const link = 'mt-6 text-sm font-semibold text-link hover:underline'

  return (
    <AuthPanel>
      <form
        noValidate
        onSubmit={(event) => {
          event.preventDefault()
          if (!ready || busy) return
          setError(null)
          if (pending) confirm.mutate()
          else if (!setupNeeded) verify.mutate()
        }}
      >
        {eyebrow}
        <h1 className="mt-1.5 text-title font-bold">{t('auth.mfaTitle')}</h1>
        <p className="mt-1 text-sm text-muted">{setupNeeded ? t('auth.mfaSetupRequired') : recovering ? t('security.recoverHelp') : t('auth.mfaHelp')}</p>
        {pending ? <AuthenticatorSetup key={pending.secret} secret={pending.secret} uri={pending.otpauth_url} /> : null}
        {setupNeeded && !pending ? null : recovering ? (
          <Field label={t('security.recoveryCode')} className="mt-4">
            <TextField className="h-control-lg" autoComplete="one-time-code" value={code} onChange={(event) => type(event.target.value)} />
          </Field>
        ) : (
          <TotpField label={pending ? t('security.sixDigit') : t('security.codeLabel')} value={code} onChange={type} />
        )}
        <div role="alert"><FieldError>{error ?? undefined}</FieldError></div>
        <div className="mt-4 flex flex-wrap gap-2">
          {setupNeeded && !pending ? (
            <Button type="button" disabled={setup.isPending} onClick={() => setup.mutate()}>{t('auth.setupMfa')}</Button>
          ) : (
            <Button type="submit" disabled={!ready || busy}>{t('auth.mfaSubmit')}</Button>
          )}
          {pending ? <Button type="button" tone="secondary" disabled={setup.isPending} onClick={() => setup.mutate()}>{t('security.newKey')}</Button> : null}
        </div>
      </form>
      {!setupNeeded && !pending ? (
        <button type="button" className={`${link} mr-6`} onClick={() => { setRecovering((on) => !on); type('') }}>
          {recovering ? t('security.useAuthenticator') : t('security.useRecovery')}
        </button>
      ) : null}
      {/* MFA is mandatory, so someone without their authenticator needs a way out. */}
      <button type="button" className={link} onClick={() => void endSession(logout)}>
        {t('errors.accessBack')}
      </button>
    </AuthPanel>
  )
}
