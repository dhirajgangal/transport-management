import { expect, it } from 'vitest'
import { breadcrumbs } from '@/components/shell/breadcrumbs'

it('builds a trail whose last entry is the current page and never a link', () => {
  expect(breadcrumbs('/')).toEqual([{ label: 'nav.dashboard' }])
  expect(breadcrumbs('/companies')).toEqual([{ label: 'nav.companies' }])
  expect(breadcrumbs('/companies/7/edit').map((crumb) => crumb.to)).toEqual(['/companies', '/companies/7', undefined])
  expect(breadcrumbs('/subscriptions/7/invoices/3').map((crumb) => crumb.to)).toEqual(['/subscriptions', '/subscriptions/7', '/subscriptions/7/billing', undefined])
})
