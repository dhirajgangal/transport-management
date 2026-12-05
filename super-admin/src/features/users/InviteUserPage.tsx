import { useRef, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate } from 'react-router'
import { ApiRequestError } from '@/api/errors'
import { createInvitation, listInvitations, type PlatformRoleName } from '@/api/platformUsers'
import { FormSection, PlatformPageHeader } from '@/components/platform'
import { Button, FieldError, TextField } from '@/components/ui'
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
  const label = 'block text-[13px] font-medium'

  return (
    <form
      className="space-y-4"
      onSubmit={(event) => {
        event.preventDefault()
        if (!ready || busy.current) return
        busy.current = true
        mutation.mutate()
      }}
      noValidate
    >
      <PlatformPageHeader eyebrow={t('team.eyebrow')} title={t('team.inviteTitle')} designGu={t('team.inviteGu')} description={t('team.inviteHelp')} />
      <DeliveryNotice delivery={delivery} />
      {mutation.isError ? <p role="alert" className="rounded-[12px] border border-danger/40 bg-[var(--surface)] px-4 py-3 text-sm">{errorText(mutation.error)}</p> : null}
      <div className="grid gap-4 lg:grid-cols-2">
        <FormSection title={t('team.identity')}>
          <div className="grid gap-4 sm:grid-cols-2">
            <label className={label}>{t('team.name')}
              <TextField className="mt-2" name="name" maxLength={160} value={name} onChange={(event) => setName(event.target.value)} />
              <FieldError>{fields.name?.[0]}</FieldError>
            </label>
            <label className={label}>{t('team.email')}
              <TextField className="mt-2" name="email" type="email" maxLength={255} value={email} onChange={(event) => setEmail(event.target.value)} />
              <FieldError>{fields.email?.[0]}</FieldError>
            </label>
            <label className={label}>{t('team.role')}
              <select className="mt-1 h-10 w-full rounded-[8px] border border-[var(--line)] bg-[var(--field)] px-3 text-[13px]" name="platform_role" value={role} onChange={(event) => setRole(event.target.value as PlatformRoleName)}>
                <option value="support">{t('roles.support')}</option>
                <option value="super_admin">{t('roles.super_admin')}</option>
              </select>
            </label>
            <label className={label}>{t('team.mfaRequirement')}
              <TextField className="mt-2" readOnly value={t('team.required')} />
            </label>
          </div>
        </FormSection>
        <FormSection title={t('team.invitation')}>
          <div className="grid gap-4 sm:grid-cols-2">
            <label className={label}>{t('team.expiry')}
              <TextField className="mt-2" readOnly value={invitations.data ? t('team.hours', { count: invitations.data.data.expires_after_hours }) : t('common.loading')} />
            </label>
            <label className={label}>{t('team.message')}
              <TextField className="mt-2" readOnly value={t('team.messageValue')} />
            </label>
          </div>
        </FormSection>
      </div>
      <div className="flex justify-end gap-2">
        <Button asChild tone="ghost" className="border border-[var(--line)] bg-[var(--surface)]"><Link to="/users">{t('saas.cancel')}</Link></Button>
        <Button type="submit" disabled={!ready || mutation.isPending}>{t('team.send')}</Button>
      </div>
    </form>
  )
}
