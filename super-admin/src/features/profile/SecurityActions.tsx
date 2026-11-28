import { useRef, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { changePassword, confirmMfa, recoveryStatus, regenerateRecoveryCodes, setupMfa, type StepUp } from '@/api/session'
import { DetailSection } from '@/components/platform'
import { Button, FieldError, TextField } from '@/components/ui'
import { AuthenticatorSetup, TotpField } from '@/features/auth/AuthenticatorSetup'
import { RecoveryCodes } from '@/features/auth/RecoveryCodes'
import { StepUpDialog } from '@/features/auth/StepUpDialog'
import { useApiErrorText } from '@/features/auth/useApiErrorText'

export const PLATFORM_PASSWORD_MINIMUM = 12

export function PasswordForm({ onClose }: { onClose: () => void }) {
  const { t } = useTranslation()
  const errorText = useApiErrorText()
  const [current, setCurrent] = useState('')
  const [password, setPassword] = useState('')
  const [confirmation, setConfirmation] = useState('')
  const busy = useRef(false)
  const change = useMutation({
    mutationFn: () => changePassword({ current_password: current, password, password_confirmation: confirmation }),
    gcTime: 0,
    onSettled: () => { busy.current = false },
  })
  const short = password !== '' && password.length < PLATFORM_PASSWORD_MINIMUM
  const different = confirmation !== '' && confirmation !== password
  const ready = current !== '' && password.length >= PLATFORM_PASSWORD_MINIMUM && confirmation === password
  const field = (label: string, value: string, set: (next: string) => void, autoComplete: string) => (
    <label className="block text-sm font-medium">{label}
      <TextField className="mt-2" type="password" autoComplete={autoComplete} value={value} onChange={(event) => set(event.target.value)} />
    </label>
  )
  return (
    <DetailSection title={t('security.changePassword')}>
      {change.isSuccess ? (
        <>
          <p role="status" className="text-sm">{t('security.passwordChanged')}</p>
          <Button type="button" tone="ghost" className="mt-3" onClick={onClose}>{t('security.close')}</Button>
        </>
      ) : (
        <form className="grid max-w-md gap-3" noValidate onSubmit={(event) => { event.preventDefault(); if (!ready || busy.current) return; busy.current = true; change.mutate() }}>
          {field(t('security.currentPassword'), current, setCurrent, 'current-password')}
          {field(t('security.newPassword'), password, setPassword, 'new-password')}
          <FieldError>{short ? t('team.accept.short', { count: PLATFORM_PASSWORD_MINIMUM }) : undefined}</FieldError>
          {field(t('team.accept.confirm'), confirmation, setConfirmation, 'new-password')}
          <FieldError>{different ? t('team.accept.mismatch') : change.isError ? errorText(change.error) : undefined}</FieldError>
          <div className="flex gap-2">
            <Button type="submit" disabled={!ready || change.isPending}>{t('security.changePassword')}</Button>
            <Button type="button" tone="ghost" onClick={onClose}>{t('saas.cancel')}</Button>
          </div>
        </form>
      )}
    </DetailSection>
  )
}

/** Recovery code status, regeneration and authenticator replacement. */
export function AuthenticatorActions() {
  const { t } = useTranslation()
  const errorText = useApiErrorText()
  const client = useQueryClient()
  const status = useQuery({ queryKey: ['platform-recovery-status'], queryFn: ({ signal }) => recoveryStatus(signal), retry: false })
  const [asking, setAsking] = useState<'codes' | 'replace' | null>(null)
  const [pending, setPending] = useState<{ secret: string; otpauth_url: string } | null>(null)
  const [code, setCode] = useState('')
  const [codes, setCodes] = useState<string[] | null>(null)
  const done = () => { setAsking(null); void client.invalidateQueries({ queryKey: ['platform-recovery-status'] }) }
  const regenerate = useMutation({ mutationFn: regenerateRecoveryCodes, gcTime: 0, onSuccess: (next) => { setCodes(next); done(); regenerate.reset() } })
  const start = useMutation({ mutationFn: (stepUp: StepUp) => setupMfa(stepUp), gcTime: 0, onSuccess: (data) => { setPending(data); setCode(''); setAsking(null); start.reset() } })
  const confirm = useMutation({ mutationFn: () => confirmMfa(code), gcTime: 0, onSuccess: (data) => { setPending(null); setCode(''); setCodes(data.recovery_codes); done(); confirm.reset() } })
  const close = () => { setAsking(null); regenerate.reset(); start.reset() }

  return (
    <DetailSection title={t('security.recoveryTitle')}>
      <p className="text-sm" data-testid="recovery-status">
        {status.isError ? t('common.unavailable') : status.data ? t('security.remaining', { count: status.data.remaining, total: 10 }) : t('common.loading')}
      </p>
      <div className="mt-3 flex flex-wrap gap-2">
        <Button type="button" onClick={() => setAsking('codes')}>{t('security.regenerate')}</Button>
        <Button type="button" tone="ghost" className="border border-[var(--line)]" onClick={() => setAsking('replace')}>{t('security.replace')}</Button>
      </div>
      {pending ? (
        <form className="max-w-md" noValidate onSubmit={(event) => { event.preventDefault(); if (code.length === 6 && !confirm.isPending) confirm.mutate() }}>
          <p className="mt-4 text-sm text-[var(--muted)]">{t('security.replaceHelp')}</p>
          <AuthenticatorSetup key={pending.secret} secret={pending.secret} uri={pending.otpauth_url} />
          <TotpField label={t('security.newCode')} value={code} onChange={(next) => { setCode(next); confirm.reset() }} />
          <FieldError>{confirm.isError ? errorText(confirm.error) : undefined}</FieldError>
          <Button type="submit" className="mt-3" disabled={code.length !== 6 || confirm.isPending}>{t('security.activate')}</Button>
        </form>
      ) : null}
      {codes ? <RecoveryCodes codes={codes} onDone={() => setCodes(null)} /> : null}
      {asking === 'codes' ? (
        <StepUpDialog title={t('security.regenerate')} body={t('security.regenerateBody')} confirmLabel={t('saas.confirm')} pending={regenerate.isPending} error={regenerate.isError ? errorText(regenerate.error) : undefined} onSubmit={(stepUp) => regenerate.mutate(stepUp)} onClose={close} />
      ) : null}
      {asking === 'replace' ? (
        <StepUpDialog title={t('security.replace')} body={t('security.replaceBody')} codeLabel={t('security.codeOrRecovery')} confirmLabel={t('saas.confirm')} pending={start.isPending} error={start.isError ? errorText(start.error) : undefined} onSubmit={(stepUp) => start.mutate(stepUp)} onClose={close} />
      ) : null}
    </DetailSection>
  )
}
