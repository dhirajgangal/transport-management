import { describe, expect, it } from 'vitest'
import { codeLabel, readableText, resourceLabel } from '@/i18n/codes'

describe('codeLabel', () => {
  it('uses the written name and the language asked for', () => {
    expect(codeLabel('trial_expiry', 'en')).toBe('Trial ends')
    expect(codeLabel('saas.complimentary.updated', 'en')).toBe('Free access changed')
    expect(codeLabel('in_progress', 'hi-IN')).toBe('जारी')
  })

  it('builds a name for a code without one', () => {
    expect(codeLabel('vehicle.driver_assigned', 'en')).toBe('Vehicle: driver assigned')
    expect(codeLabel('platform.user.activated', 'en')).toBe('Platform: user activated')
    expect(codeLabel(null, 'en')).toBe('')
  })

  it('replaces only the code at the end of a notification body', () => {
    expect(readableText('Acme Co. · complimentary.granted', 'en')).toBe('Acme Co. · Free access granted')
    expect(readableText('Subscription pending_payment', 'en')).toBe('Subscription awaiting payment')
    expect(readableText('Please review the invoice.', 'en')).toBe('Please review the invoice.')
  })
})

it('names a resource from its class', () => {
  expect(resourceLabel('App\\Domain\\Sync\\Models\\SyncDevice', 'en')).toBe('Sync device')
  expect(resourceLabel('App\\Domain\\SaaS\\Models\\SaasInvoice', 'en')).toBe('Invoice')
  expect(resourceLabel('saas_subscription', 'en')).toBe('Subscription')
})
