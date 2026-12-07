import { mkdirSync } from 'node:fs'
import path from 'node:path'
import { expect, test, type Page } from '@playwright/test'

const outDir = path.join('e2e', 'screenshots', 'phase-8c')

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

const dashboard = {
  success: true,
  data: {
    period: { from: '2026-06-01', to: '2026-11-26', timezone: 'Asia/Kolkata' },
    companies: { total: 6, active: 4, trial: 1, suspended: 1, expired: 0, new_in_period: 6 },
    subscriptions: { entity: 'current_subscription', active: 3, trial: 1, expired: 0, suspended: 1, past_due: 0, pending_payment: 0, cancelled: 0, none: 1 },
    upcoming_period_expirations: {
      within_days: 30,
      count: 1,
      rows: [{
        company_id: 7,
        company_name: 'Yearly Haul',
        subscription_id: 3,
        plan_name: 'Growth',
        kind: 'period_expiry',
        ends_at: '2026-12-06T00:00:00Z',
        automatic_renewal: false,
      }],
    },
    automatic_renewals: { available: false, reason: 'automatic_renewal_charges_enabled is false' },
    growth: { basis: 'current_subscriptions_started_at', available: true, has_activity: true, points: [{ month: '2026-11', count: 3 }] },
    revenue: {
      definition: 'snapshot',
      excluded_unpriced_active: 0,
      contracted_mrr: [{ currency: 'INR', amount: '599.50' }, { currency: 'USD', amount: '10.00' }],
      verified_payments: [{ currency: 'INR', amount: '25.00' }],
      failed_payments: [],
      synthetic_payments: [{ currency: 'INR', amount: '50.00' }],
      pending_invoices: [],
      outstanding_invoices: [],
    },
    runtime: { live_gateway_enabled: false, automatic_renewal_charges_enabled: false, test_provider: 'test' },
  },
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

test('dashboard uses the aggregate payload and does not draw an empty history chart', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 })
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
  await page.route('**/api/v1/me/preferences', (route) => route.fulfill({ json: { success: true, data: { user: session.data.user } } }))
  await page.route('**/api/v1/platform/notifications/unread-count', (route) => route.fulfill({ json: { success: true, data: { unread_count: 0 } } }))
  await page.route('**/api/v1/platform/audit-events**', (route) => route.fulfill({ json: { success: true, data: { audit_events: [] }, meta: { page: 1, per_page: 25, total: 0 } } }))
  await page.route('**/api/v1/auth/platform/session', (route) => route.fulfill({ json: session }))
  await page.route('**/api/v1/health', (route) => route.fulfill({ json: { success: true, data: { status: 'ok' } } }))
  await page.route('**/api/v1/platform/companies?**', (route) => route.fulfill({
    json: { success: true, data: { companies: [] }, meta: { page: 1, per_page: 1, total: 6 } },
  }))
  await page.route('**/api/v1/platform/dashboard**', (route) => route.fulfill({ json: dashboard }))
  await page.goto('/')
  await expect(page.getByRole('heading', { name: 'Platform overview' })).toBeVisible()
  await expect(page.getByText('₹599.50').first()).toBeVisible()
  await expect(page.getByText('USD 10.00')).toBeVisible()
  await expect(page.getByTestId('growth-chart')).toBeVisible()
  await expect(page.getByTestId('lifecycle-chart')).toBeVisible()
  await expect(page.getByText('Current subscriptions')).toBeVisible()
  await expect(page.getByRole('link', { name: 'Yearly Haul' })).toBeVisible()
  await expect(page.getByText('These dates are expirations. They are not confirmed automatic renewals.')).toBeVisible()
  await expect(page.getByText('The live payment gateway is off.')).toBeVisible()
  await expect(page.getByText('Jun', { exact: true })).toHaveCount(0)
  await expect(page.getByRole('link', { name: 'Subscriptions', exact: true })).toBeVisible()
  await expect(page.getByRole('link', { name: 'Audit log', exact: true })).toBeVisible()
  await expect(page.getByRole('navigation', { name: 'Menu' }).getByRole('link', { name: 'Billing & payments', exact: true })).toBeVisible()
  await shot(page, 'dashboard-light.png')
  await page.getByTestId('theme-switch').selectOption('dark')
  await shot(page, 'dashboard-dark.png')
  await page.getByTestId('theme-switch').selectOption('light')
  await page.getByTestId('language-switch').selectOption('hi')
  await expect(page.getByText('પ્લેટફોર્મ સારાંશ')).toHaveCount(0)
  await page.setViewportSize({ width: 390, height: 844 })
  const size = await page.evaluate(() => ({
    scrollWidth: document.documentElement.scrollWidth,
    clientWidth: document.documentElement.clientWidth,
  }))
  expect(size.scrollWidth).toBeLessThanOrEqual(size.clientWidth + 1)
  await shot(page, 'dashboard-390.png')

  await page.unroute('**/api/v1/platform/dashboard**')
  await page.route('**/api/v1/platform/dashboard**', (route) => route.fulfill({
    json: {
      ...dashboard,
      data: { ...dashboard.data, growth: { ...dashboard.data.growth, has_activity: false, points: [{ month: '2026-11', count: 0 }] } },
    },
  }))
  await page.setViewportSize({ width: 1440, height: 900 })
  await page.getByTestId('language-switch').selectOption('en')
  await page.goto('/')
  // Company growth and the paid-revenue chart both have no series here.
  await expect(page.getByText('A growth series is not available yet.')).toHaveCount(2)
  await expect(page.getByTestId('growth-chart')).toHaveCount(0)
})
