export type Crumb = { label: string; to?: string; params?: Record<string, string> }

const sections: Record<string, string> = {
  companies: 'nav.companies',
  subscriptions: 'nav.subscriptions',
  plans: 'nav.plans',
  features: 'nav.features',
  billing: 'nav.billing',
  reports: 'nav.reports',
  support: 'nav.supportAccess',
  notifications: 'nav.notifications',
  users: 'nav.usersRoles',
  audit: 'nav.audit',
  settings: 'nav.settings',
  profile: 'nav.profile',
}

/** Translation keys for the trail to the current route. The last entry is the page itself. */
export function breadcrumbs(pathname: string): Crumb[] {
  const [section, first, second, third] = pathname.split('/').filter(Boolean)
  if (!section) return [{ label: 'nav.dashboard' }]
  const label = sections[section]
  if (!label) return [{ label: section === 'blocked' || section === 'later' ? 'nav.groupUnavailable' : 'common.superAdmin' }]
  const trail: Crumb[] = [{ label, to: `/${section}` }]
  if (first === 'new') trail.push({ label: 'crumbs.new' })
  else if (first === 'roles') trail.push({ label: 'crumbs.roles' })
  else if (first === 'invite') trail.push({ label: 'crumbs.invite' })
  else if (first === 'sessions') trail.push({ label: 'crumbs.sessions' })
  else if (first) {
    trail.push({ label: 'crumbs.record', to: section === 'companies' || section === 'subscriptions' ? `/${section}/${first}` : undefined, params: { id: first } })
    if (second === 'edit') trail.push({ label: 'crumbs.edit' })
    if (second === 'members') trail.push({ label: 'crumbs.member' })
    if (second === 'billing') trail.push({ label: 'crumbs.billing' })
    if (second === 'invoices') trail.push({ label: 'crumbs.billing', to: `/${section}/${first}/billing` }, { label: 'crumbs.invoice', params: { id: third ?? '' } })
  }
  const last = trail[trail.length - 1]
  if (last) delete last.to
  return trail
}
