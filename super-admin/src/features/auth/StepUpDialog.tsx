import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import type { StepUp } from '@/api/session'
import { Button, FieldError, TextField } from '@/components/ui'

/** Asks for the password and a second factor again before a sensitive action. Mounted only while open. */
export function StepUpDialog({ title, body, codeLabel, confirmLabel, pending, error, onSubmit, onClose }: {
  title: string
  body: string
  codeLabel?: string
  confirmLabel: string
  pending: boolean
  error?: string
  onSubmit: (stepUp: StepUp) => void
  onClose: () => void
}) {
  const { t } = useTranslation()
  const [password, setPassword] = useState('')
  const [code, setCode] = useState('')
  const ready = password !== '' && code.trim().length >= 6
  return (
    <div className="fixed inset-0 z-50 flex items-end justify-center bg-black/40 p-4 sm:items-center" role="presentation">
      <form
        role="dialog"
        aria-modal="true"
        aria-labelledby="step-up-title"
        className="w-full max-w-md rounded-[15px] bg-[var(--surface)] p-5 shadow-lg"
        onKeyDown={(event) => { if (event.key === 'Escape' && !pending) onClose() }}
        onSubmit={(event) => {
          event.preventDefault()
          if (ready && !pending) onSubmit({ password, code: code.trim() })
        }}
        noValidate
      >
        <h2 id="step-up-title" className="text-lg font-semibold">{title}</h2>
        <p className="mt-2 text-sm text-[var(--muted)]">{body}</p>
        <label className="mt-4 block text-sm font-medium">{t('security.yourPassword')}
          <TextField className="mt-2" type="password" autoComplete="current-password" autoFocus value={password} onChange={(event) => setPassword(event.target.value)} />
        </label>
        <label className="mt-3 block text-sm font-medium">{codeLabel ?? t('security.authenticatorCode')}
          <TextField className="mt-2" autoComplete="one-time-code" value={code} onChange={(event) => setCode(event.target.value)} />
        </label>
        <FieldError>{error}</FieldError>
        <div className="mt-4 flex justify-end gap-2">
          <Button type="button" tone="ghost" onClick={onClose} disabled={pending}>{t('saas.cancel')}</Button>
          <Button type="submit" disabled={!ready || pending}>{confirmLabel}</Button>
        </div>
      </form>
    </div>
  )
}
