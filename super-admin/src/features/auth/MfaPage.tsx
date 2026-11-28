import { useMutation, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Navigate, useNavigate } from 'react-router'
import { ApiRequestError } from '@/api/errors'
import { confirmMfa, setupMfa, verifyMfa } from '@/api/session'
import { AuthPanel } from '@/features/auth/AuthPanel'
import { Button, FieldError, TextField } from '@/components/ui'

import { useSessionLock } from '@/features/auth/sessionBoundary'

export function MfaPage() {
  const lock = useSessionLock((state) => state.lock)
  return lock ? <Navigate to="/login" replace /> : <MfaForm />
}

function MfaForm() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const [code, setCode] = useState('')
  const [secret, setSecret] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)

  const verify = useMutation({
    mutationFn: () => verifyMfa(code),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['platform-session'] })
      await navigate('/')
    },
    onError: (reason) => setError(reason instanceof ApiRequestError ? reason.message : t('common.error')),
  })

  const setup = useMutation({
    mutationFn: setupMfa,
    onSuccess: (data) => setSecret(data.secret),
    onError: (reason) => setError(reason instanceof ApiRequestError ? reason.message : t('common.error')),
  })

  const confirm = useMutation({
    mutationFn: () => confirmMfa(code),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['platform-session'] })
      await navigate('/')
    },
    onError: (reason) => setError(reason instanceof ApiRequestError ? reason.message : t('common.error')),
  })

  return (
    <AuthPanel>
    <form
      onSubmit={(event) => {
        event.preventDefault()
        if (secret) confirm.mutate()
        else verify.mutate()
      }}
    >
      <p className="text-xs font-semibold tracking-[0.14em] text-primary uppercase">{t('auth.secureEyebrow')}</p>
      <h1 className="page-title mt-2 text-[var(--ink)]">{t('auth.mfaTitle')}</h1>
      <p className="mt-2 text-sm text-[var(--muted)]">{t('auth.mfaHelp')}</p>
      {secret ? <p className="mt-3 break-all text-sm">{t('auth.secret')}: {secret}</p> : null}
      <label className="mt-6 block text-sm font-medium">
        {t('auth.mfaTitle')}
        <TextField className="mt-2 py-3" inputMode="numeric" autoComplete="one-time-code" value={code} onChange={(event) => setCode(event.target.value)} />
      </label>
      <FieldError>{error ?? undefined}</FieldError>
      <div className="mt-4 flex gap-2">
        <Button type="submit" disabled={code.trim().length < 6 || verify.isPending || confirm.isPending}>
          {t('auth.mfaSubmit')}
        </Button>
        <Button type="button" tone="ghost" onClick={() => setup.mutate()}>
          {t('auth.setupMfa')}
        </Button>
      </div>
    </form>
    </AuthPanel>
  )
}
