import { mkdirSync } from 'node:fs'
import path from 'node:path'
import { expect, test, type Page } from '@playwright/test'

const outDir = path.join('e2e', 'screenshots', 'phase-8b')

const session = {
  success: true,
  data: {
    mfa_satisfied: true,
    user: {
      id: 1,
      name: 'Platform Admin',
      email: 'admin@transportpro.test',
      mobile: null,
      locale: 'en',
      preferred_theme: 'light',
      status: 'active',
      is_platform_admin: true,
      platform_role: 'super_admin',
      mfa_enabled: false,
      last_login_at: null,
    },
  },
}

const company = {
  id: 7,
  uuid: '00000000-0000-4000-8000-000000000007',
  name: 'Foundation Transport',
  code: 'FOUND001',
  status: 'trial',
  timezone: 'Asia/Kolkata',
  currency: 'INR',
  contact_name: null,
  contact_mobile: null,
  contact_email: null,
  city: null,
  address: null,
  has_logo: false,
  suspended_at: null,
  suspended_reason: null,
}

function subscriptionBody(status = 'trial_active') {
  return {
    success: true,
    data: {
      company: { id: 7, subscription_enforcement: false, subscription_onboarded_at: null },
      access_type: status === 'trial_active' ? 'trial' : status === 'suspended' ? 'suspended' : 'paid',
      subscription: {
        id: 12,
        company_id: 7,
        status,
        billing_interval: 'monthly',
        currency: 'INR',
        price_snapshot: '2499.50',
        trial_started_at: '2026-11-01T00:00:00Z',
        trial_ends_at: '2026-11-15T00:00:00Z',
        started_at: null,
        current_period_start: '2026-11-01T00:00:00Z',
        current_period_end: '2026-12-01T00:00:00Z',
        suspended_at: null,
        plan: { id: 4, code: 'GROWTH', name: 'Growth' },
        plan_version: { id: 9, version_number: 2 },
      },
      entitlements: {
        mode: 'enforced',
        allows_operational_access: true,
        status,
        feature_codes: ['vehicles.manage', 'fastag.sync.synthetic'],
        limits: { vehicles: 10, drivers: null, users: 5, storage_bytes: 10 },
        usage: { vehicles: 2, drivers: 4, users: null, storage_bytes: 11 },
        policies: { grace_period_enabled: false, proration_enabled: false, repeat_trial_allowed: false },
        live_gateway_enabled: false,
        pending_ops_preserved_on_entitlement_change: true,
      },
    },
  }
}

const usage = {
  success: true,
  data: {
    usage: { vehicles: 2, drivers: 4, users: null, storage_bytes: 11 },
    limits: { vehicles: 10, drivers: null, users: 5, storage_bytes: 10 },
  },
}

const billing = {
  success: true,
  data: {
    invoices: [
      {
        id: 18,
        invoice_number: 'SAAS-INV-0108',
        currency: 'INR',
        subtotal: '2400.00',
        tax_total: '99.50',
        total: '2499.50',
        status: 'issued',
        issued_at: '2026-11-12T00:00:00Z',
        due_at: '2026-11-20T00:00:00Z',
        paid_at: null,
        price_snapshot: { price_monthly: '2499.50' },
      },
    ],
    payments: [
      {
        id: 3,
        provider: 'test',
        provider_reference: 'SYN-1',
        currency: 'INR',
        amount: '2499.50',
        status: 'pending',
        failure_code: null,
        verified_at: null,
        request_payload: { secret: 'do-not-render-payload' },
        verified_payload: { token: 'do-not-render-token' },
      },
    ],
  },
}

const audit = {
  success: true,
  data: {
    audit_events: [
      {
        id: 42,
        actor_user_id: 1,
        company_id: 7,
        action: 'saas.subscription.trial_extended',
        subject_type: 'saas_subscription',
        subject_id: 12,
        meta: { password: 'do-not-render-secret', note: 'trial days' },
        ip_address: '127.0.0.1',
        created_at: '2026-11-20T05:12:00Z',
      },
    ],
  },
  meta: { page: 1, per_page: 25, total: 1 },
}

async function settle(page: Page) {
  await page.evaluate(() => document.fonts.ready)
  await page.waitForFunction(() => [...document.images].every((image) => image.complete))
  await expect(page.locator('.animate-pulse')).toHaveCount(0)
}

async function shot(page: Page, name: string) {
  mkdirSync(outDir, { recursive: true })
  await settle(page)
  await page.screenshot({ path: path.join(outDir, name), fullPage: true })
}

async function noDocumentOverflow(page: Page) {
  const size = await page.evaluate(() => ({
    scrollWidth: document.documentElement.scrollWidth,
    clientWidth: document.documentElement.clientWidth,
  }))
  expect(size.scrollWidth).toBeLessThanOrEqual(size.clientWidth + 1)
}

async function install(page: Page) {
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
  await page.route('**/api/v1/me/preferences', (route) => route.fulfill({ json: { success: true, data: { user: session.data.user } } }))
  await page.route('**/api/v1/platform/notifications/unread-count', (route) => route.fulfill({ json: { success: true, data: { unread_count: 0 } } }))
  await page.route('**/api/v1/auth/platform/session', (route) => route.fulfill({ json: session }))
  await page.route('**/api/v1/health', (route) => route.fulfill({ json: { success: true, data: { status: 'ok' } } }))
  await page.route('**/api/v1/platform/companies?**', (route) => route.fulfill({
    json: { success: true, data: { companies: [company] }, meta: { page: 1, per_page: 20, total: 1 } },
  }))
  await page.route('**/api/v1/platform/saas/subscriptions**', (route) => {
    if (/\/subscriptions\/\d+/.test(route.request().url())) return route.fallback()
    return route.fulfill({
      json: {
        success: true,
        data: {
          subscriptions: [{
            company_id: 7,
            company_name: 'Foundation Transport',
            company_code: 'FOUND001',
            company_status: 'trial',
            subscription_id: 12,
            subscription_status: 'trial_active',
            plan_name: 'Growth',
            plan_code: 'GROWTH',
            plan_version: 2,
            billing_interval: 'monthly',
            currency: 'INR',
            price_snapshot: '2499.50',
            trial_ends_at: '2026-11-15T00:00:00Z',
            current_period_end: '2026-12-01T00:00:00Z',
            renewal_available: false,
          }],
          counts: { entity: 'current_subscription', active: 0, trial: 1, expired: 0, suspended: 0, past_due: 0, pending_payment: 0, cancelled: 0, none: 0 },
        },
        meta: { page: 1, per_page: 20, total: 1 },
      },
    })
  })
  await page.route('**/api/v1/platform/saas/companies/7/subscription', (route) => route.fulfill({ json: subscriptionBody() }))
  await page.route('**/api/v1/platform/saas/companies/7/usage', (route) => route.fulfill({ json: usage }))
  await page.route('**/api/v1/platform/saas/companies/7/subscription-events', (route) => route.fulfill({
    json: { success: true, data: { events: [{ id: 1, event_type: 'trial.extended', from_status: 'trial_active', to_status: 'trial_active', actor_user_id: 1, occurred_at: '2026-11-20T05:12:00Z', payload: null }] } },
  }))
  await page.route('**/api/v1/platform/saas/companies/7/complimentary', (route) => route.fulfill({
    json: {
      success: true,
      data: { company: { id: 7, name: 'Foundation Transport', status: 'trial' }, access_type: 'trial', current_is_complimentary: false, history: [], approved_features: [], unpaid_invoices: 0 },
    },
  }))
  await page.route('**/api/v1/platform/saas/companies/7/billing', (route) => route.fulfill({ json: billing }))
  await page.route('**/api/v1/platform/companies/7', (route) => route.fulfill({ json: { success: true, data: { company } } }))
  await page.route('**/api/v1/platform/saas/plans', (route) => route.fulfill({ json: { success: true, data: { plans: [] } } }))
  await page.route('**/api/v1/platform/saas/features', (route) => route.fulfill({
    json: {
      success: true,
      data: {
        features: [
          { code: 'vehicles.manage', name: 'Vehicles', description: null, module_group: 'fleet', availability: 'available', is_active: true, operational: true },
          { code: 'fastag.sync.synthetic', name: 'Synthetic FASTag', description: null, module_group: 'fastag', availability: 'available', is_active: true, operational: true },
        ],
      },
    },
  }))
  await page.route('**/api/v1/platform/audit-events**', (route) => {
    if (/\/audit-events\/\d+/.test(route.request().url())) {
      return route.fulfill({ json: { success: true, data: { audit_event: audit.data.audit_events[0] } } })
    }
    return route.fulfill({ json: audit })
  })
}

test('subscription directory keeps company status separate and does not invent totals', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 })
  await install(page)
  await page.goto('/subscriptions')
  await expect(page.getByRole('heading', { level: 1, name: 'Subscriptions' })).toBeVisible()
  // Only the selected language is shown.
  await expect(page.getByText('સબ્સ્ક્રિપ્શન')).toHaveCount(0)
  await expect(page.getByTestId('subscription-total-active')).toContainText('0')
  await expect(page.getByTestId('subscription-total-trial')).toContainText('1')
  await expect(page.getByRole('link', { name: 'Foundation Transport' })).toBeVisible()
  await expect(page.getByText('Trial', { exact: true }).first()).toBeVisible()
  await expect(page.getByText('Growth')).toBeVisible()
  // The price appears once, on its own row, and never as a directory total.
  await expect(page.getByText('₹2,499.50')).toHaveCount(1)
  await expect(page.getByTestId('subscription-total-active')).not.toContainText('₹')
  await shot(page, 'subscriptions-light.png')
  await page.getByTestId('theme-switch').selectOption('dark')
  await shot(page, 'subscriptions-dark.png')
  await page.getByTestId('theme-switch').selectOption('light')
  await page.getByTestId('language-switch').selectOption('hi')
  await expect(page.getByRole('heading', { level: 1, name: 'सब्सक्रिप्शन' })).toBeVisible()
  await expect(page.getByText('સબ્સ્ક્રિપ્શન')).toHaveCount(0)
  await page.getByTestId('language-switch').selectOption('en')
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto('/subscriptions')
  await expect(page.getByRole('link', { name: 'Foundation Transport' })).toBeVisible()
  await noDocumentOverflow(page)
  const table = page.locator('.table-scroll').first()
  const widths = await table.evaluate((element) => ({ scrollWidth: element.scrollWidth, clientWidth: element.clientWidth }))
  // Rows are cards on a phone, so the table does not scroll sideways.
  expect(widths.scrollWidth).toBeLessThanOrEqual(widths.clientWidth + 1)
  await shot(page, 'subscriptions-390.png')
})

test('subscription detail shows the stored snapshot, limits, and guarded actions', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 })
  await install(page)
  let extendPosts = 0
  await page.route('**/api/v1/platform/saas/subscriptions/12/extend-trial', async (route) => {
    extendPosts += 1
    const body = route.request().postDataJSON() as { extra_days?: number }
    expect(body.extra_days).toBe(9)
    await route.fulfill({ json: subscriptionBody('trial_active') })
  })
  await page.goto('/subscriptions/7')
  await expect(page.getByRole('heading', { level: 1, name: 'Subscription 12' })).toBeVisible()
  await expect(page.getByText('v2').first()).toBeVisible()
  await expect(page.getByText('₹2,499.50').first()).toBeVisible()
  await expect(page.getByTestId('usage-drivers')).toContainText('Unlimited')
  await expect(page.getByTestId('usage-users')).toContainText('Unknown')
  await expect(page.getByTestId('usage-storage')).toContainText('Over limit')
  await expect(page.getByTestId('usage-vehicles')).toContainText('Within limit')
  await expect(page.getByTestId('entitlement-fastag.sync.synthetic')).toContainText('Test only · on')
  await expect(page.getByTestId('access-banner')).toContainText('Trial')
  // No balance is invented: the page has no balance figure at all.
  await expect(page.getByText('Balance due')).toHaveCount(0)
  // A trial is not renewed, so no renewal control is drawn.
  await expect(page.getByRole('button', { name: 'Renew', exact: true })).toHaveCount(0)
  await shot(page, 'subscription-detail-light.png')
  await page.getByTestId('theme-switch').selectOption('dark')
  await shot(page, 'subscription-detail-dark.png')
  await page.getByTestId('theme-switch').selectOption('light')

  await page.getByRole('tab', { name: 'Manage' }).click()
  await page.getByTestId('extend-days').fill('9')
  await page.getByTestId('extend-trial').click()
  await page.getByRole('button', { name: 'Confirm' }).click()
  await expect.poll(() => extendPosts).toBe(1)
  await expect(page.getByRole('dialog')).toHaveCount(0)

  let release = () => undefined
  let suspendPosts = 0
  await page.route('**/api/v1/platform/saas/subscriptions/12/suspend', async (route) => {
    suspendPosts += 1
    await new Promise<void>((resolve) => {
      release = resolve
    })
    await route.fulfill({ json: subscriptionBody('suspended') })
  })
  await page.getByTestId('suspend-subscription').click()
  const confirm = page.getByRole('button', { name: 'Confirm' })
  await confirm.click()
  await expect(confirm).toBeDisabled()
  expect(suspendPosts).toBe(1)
  release()
  await expect(page.getByRole('dialog')).toHaveCount(0)

  await page.unroute('**/api/v1/platform/saas/subscriptions/12/suspend')
  await page.route('**/api/v1/platform/saas/subscriptions/12/suspend', (route) => route.fulfill({
    status: 422,
    json: { success: false, error: { code: 'subscription_trial_extend_invalid', message: 'Trial extension only allowed for trial states.' } },
  }))
  await page.route('**/api/v1/platform/saas/companies/7/subscription', (route) => route.fulfill({ json: subscriptionBody('active') }))
  await page.reload()
  await expect(page.getByTestId('reactivate-subscription')).toHaveCount(0)
  await page.getByTestId('suspend-subscription').click()
  await page.getByRole('button', { name: 'Confirm' }).click()
  await expect(page.getByRole('alert')).toContainText('Trial extension only allowed for trial states.')
  await expect(page.getByRole('heading', { level: 1, name: 'Subscription 12' })).toBeVisible()

  await page.route('**/api/v1/platform/saas/companies/7/plan-change-requests/4/apply', (route) => route.fulfill({ json: subscriptionBody('active') }))
  await page.getByTestId('plan-change-id').fill('4')
  await page.getByTestId('apply-plan-change').click()
  await page.getByRole('button', { name: 'Confirm' }).click()
  await expect(page.getByRole('dialog')).toHaveCount(0)
})

test('billing keeps decimal strings and labels synthetic payments', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 })
  await install(page)
  await page.goto('/subscriptions/7/billing')
  await expect(page.getByRole('heading', { level: 1, name: 'SaaS invoices' })).toBeVisible()
  await expect(page.getByTestId('invoice-total-18')).toContainText('₹2,499.50')
  await expect(page.getByTestId('payment-amount-3')).toContainText('₹2,499.50')
  await expect(page.getByTestId('synthetic-payment')).toBeVisible()
  await expect(page.getByText('do-not-render-payload')).toHaveCount(0)
  await expect(page.getByText('do-not-render-token')).toHaveCount(0)
  // Payments are recorded on an invoice, and the list offers no export.
  await expect(page.getByRole('button', { name: /export/i })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Record payment' })).toHaveCount(0)
  await shot(page, 'billing-light.png')
  await page.getByTestId('theme-switch').selectOption('dark')
  await shot(page, 'billing-dark.png')
  await page.getByTestId('theme-switch').selectOption('light')
  await page.getByRole('link', { name: 'SAAS-INV-0108' }).click()
  await expect(page.getByTestId('invoice-total')).toContainText('₹2,499.50')
  await expect(page.getByText('₹2,400.00')).toBeVisible()
  await expect(page.getByText('₹99.50')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Record payment' })).toBeDisabled()
  await expect(page.getByRole('button', { name: 'Download invoice' })).toBeEnabled()
  await shot(page, 'invoice-detail-light.png')
  await page.getByTestId('theme-switch').selectOption('dark')
  await shot(page, 'invoice-detail-dark.png')
  await page.setViewportSize({ width: 390, height: 844 })
  await page.getByTestId('theme-switch').selectOption('light')
  await noDocumentOverflow(page)
  await shot(page, 'invoice-detail-390.png')
})

test('audit log is read-only and redacts secrets', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 })
  await install(page)
  await page.goto('/audit')
  await expect(page.getByRole('heading', { level: 1, name: 'Audit log' })).toBeVisible()
  await expect(page.getByTestId('audit-meta-42')).toContainText('[redacted]')
  await expect(page.getByTestId('audit-meta-42')).toContainText('trial days')
  await expect(page.getByText('do-not-render-secret')).toHaveCount(0)
  await expect(page.getByText('127.0.0.1')).toHaveCount(0)
  await expect(page.getByRole('button', { name: /Export/ })).toHaveCount(0)
  await shot(page, 'audit-light.png')
  await page.getByTestId('theme-switch').selectOption('dark')
  await shot(page, 'audit-dark.png')
  await page.getByTestId('theme-switch').selectOption('light')
  await page.getByRole('link', { name: 'Subscription: trial extended' }).click()
  await expect(page.getByTestId('audit-detail')).toContainText('[redacted]')
  await expect(page.getByText('This event cannot be edited or deleted.')).toBeVisible()
  await shot(page, 'audit-event-light.png')
  await page.setViewportSize({ width: 390, height: 844 })
  await noDocumentOverflow(page)
  await shot(page, 'audit-390.png')
})
