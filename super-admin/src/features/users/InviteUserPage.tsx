import { useRef, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate } from 'react-router'
import { ApiRequestError } from '@/api/errors'
import { createInvitation, listInvitations, type PlatformRoleName } from '@/api/platformUsers'
import { PageHeader, FormActions } from '@/components/platform'
import { Alert, Button, Card, Field, Select, TextField } from '@/components/ui'
import { DeliveryNotice, SuperAdminOnly, useErrorText } from '@/features/users/shared'

export function InviteUserPage() {
  const { t } = useTranslation()
  return <SuperAdminOnly title={t('team.inviteTitle')}><InviteForm /></SuperAdminOnly>
}

function InviteForm() {
  const { t } = useTranslation()
  const errorText = useErrorText()
  const navigate = useNavigate()
  const client = useQueryClient()
  const busy = useRef(false)
  const [name, setName] = useState('')
  const [email, setEmail] = useState('')
  // Least privilege by default.
  const [role, setRole] = useState<PlatformRoleName>('support')
  const invitations = useQuery({ queryKey: ['platform-invitations', 1], queryFn: ({ signal }) => listInvitations(1, signal) })
  const delivery = invitations.data?.data.delivery
  const mutation = useMutation({
    mutationFn: () => createInvitation({ name: name.trim(), email: email.trim(), platform_role: role }),
    onSuccess: async (body) => {
      await client.invalidateQueries({ queryKey: ['platform-invitations'] })
      await navigate('/users', { state: { invited: body.data.invitation.email } })
    },
    onSettled: () => { busy.current = false },
  })
  const fields = mutation.error instanceof ApiRequestError ? mutation.error.fieldErrors : {}
  const ready = name.trim() !== '' && email.trim() !== '' && delivery?.available === true

  return (
    <form
      className="space-y-3"
      onSubmit={(event) => {
        event.preventDefault()
        if (!ready || busy.current) return
        busy.current = true
        mutation.mutate()
      }}
      noValidate
    >
      <PageHeader title={t('team.inviteTitle')} description={t('team.inviteHelp')} />
      <DeliveryNotice delivery={delivery} />
      {mutation.isError ? <Alert tone="bad">{errorText(mutation.error)}</Alert> : null}
      <div className="grid items-start gap-3 lg:grid-cols-[2fr_1fr]">
        <Card title={t('team.identity')}>
          <div className="grid items-start gap-3 sm:grid-cols-2">
            <Field label={t('team.name')} required error={fields.name?.[0]}>
              <TextField name="name" required maxLength={160} value={name} onChange={(event) => setName(event.target.value)} />
            </Field>
            <Field label={t('team.email')} required error={fields.email?.[0]}>
              <TextField name="email" type="email" required maxLength={255} value={email} onChange={(event) => setEmail(event.target.value)} />
            </Field>
            <Field label={t('team.role')}>
              <Select name="platform_role" value={role} onChange={(event) => setRole(event.target.value as PlatformRoleName)}>
                <option value="support">{t('roles.support')}</option>
                <option value="super_admin">{t('roles.super_admin')}</option>
              </Select>
            </Field>
            <Field label={t('team.mfaRequirement')}>
              <TextField readOnly value={t('team.required')} />
            </Field>
          </div>
        </Card>
        <Card title={t('team.invitation')}>
          <div className="grid gap-3">
            <Field label={t('team.expiry')}>
              <TextField readOnly value={invitations.data ? t('team.hours', { count: invitations.data.data.expires_after_hours }) : t('common.loading')} />
            </Field>
            <Field label={t('team.message')}>
              <TextField readOnly value={t('team.messageValue')} />
            </Field>
          </div>
        </Card>
      </div>
      <FormActions>
        <Button asChild tone="ghost"><Link to="/users">{t('saas.cancel')}</Link></Button>
        <Button type="submit" loading={mutation.isPending} disabled={!ready}>{t('team.send')}</Button>
      </FormActions>
    </form>
  )
}
