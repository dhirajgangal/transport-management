import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import type { StepUp } from '@/api/session'
import { Modal } from '@/components/overlays'
import { Alert, Button, Field, TextField } from '@/components/ui'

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
    <Modal
      title={title}
      description={body}
      locked={pending}
      onClose={onClose}
      onSubmit={(event) => {
        event.preventDefault()
        if (ready && !pending) onSubmit({ password, code: code.trim() })
      }}
      footer={(
        <>
          <Button type="button" tone="secondary" onClick={onClose} disabled={pending}>{t('saas.cancel')}</Button>
          <Button type="submit" loading={pending} disabled={!ready}>{confirmLabel}</Button>
        </>
      )}
    >
      <div className="space-y-3">
        <Field label={t('security.yourPassword')} required>
          <TextField type="password" autoComplete="current-password" autoFocus value={password} onChange={(event) => setPassword(event.target.value)} />
        </Field>
        <Field label={codeLabel ?? t('security.authenticatorCode')} required>
          <TextField autoComplete="one-time-code" value={code} onChange={(event) => setCode(event.target.value)} />
        </Field>
        {error ? <Alert tone="bad">{error}</Alert> : null}
      </div>
    </Modal>
  )
}
