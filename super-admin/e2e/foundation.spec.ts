import { expect, test } from '@playwright/test'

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
      preferred_theme: 'system',
      status: 'active',
      is_platform_admin: true,
      platform_role: 'super_admin',
      mfa_enabled: false,
      last_login_at: null,
    },
  },
}

async function signedIn(page: import('@playwright/test').Page) {
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
  await page.route('**/api/v1/me/preferences', (route) => route.fulfill({ json: { success: true, data: { user: session.data.user } } }))
  await page.route('**/api/v1/platform/notifications/unread-count', (route) => route.fulfill({ json: { success: true, data: { unread_count: 0 } } }))
  await page.route('**/api/v1/platform/audit-events**', (route) => route.fulfill({ json: { success: true, data: { audit_events: [] }, meta: { page: 1, per_page: 25, total: 0 } } }))
  await page.route('**/api/v1/auth/platform/session', (route) => route.fulfill({ json: session }))
  await page.route('**/api/v1/health', (route) =>
    route.fulfill({
      json: {
        success: true,
        data: {
          service: 'TransportPro API',
          version: 'v1',
          environment: 'testing',
          status: 'ok',
          database: { connected: true, driver: 'mysql', database: 'transportpro_testing' },
          timestamp: '2026-11-25T00:00:00Z',
        },
      },
    }),
  )
  // The dashboard aggregate is down here, so its metrics must read as unavailable.
  await page.route('**/api/v1/platform/dashboard**', (route) =>
    route.fulfill({ status: 503, json: { success: false, error: { code: 'unavailable', message: 'Unavailable.' } } }),
  )
  await page.route('**/api/v1/platform/company-status-counts', (route) =>
    route.fulfill({ json: { success: true, data: { companies: { total: 1, trial: 1 } } } }),
  )
  await page.route('**/api/v1/platform/saas/company-summaries**', (route) =>
    route.fulfill({ json: { success: true, data: { summaries: [] } } }),
  )
  await page.route('**/api/v1/platform/companies**', (route) =>
    route.fulfill({
      json: {
        success: true,
        data: {
          companies: [
            {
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
            },
          ],
        },
        meta: { page: 1, per_page: 20, total: 1 },
      },
    }),
  )
}

test('login renders in light and dark', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 })
  await page.goto('/login')
  await expect(page.getByRole('heading', { name: 'Platform sign in' })).toBeVisible()
  await page.screenshot({ path: 'e2e/screenshots/login-light-desktop.png', fullPage: true })
  await page.getByTestId('theme-switch').selectOption('dark')
  await expect(page.locator('html')).toHaveClass(/dark/)
  await page.screenshot({ path: 'e2e/screenshots/login-dark-desktop.png', fullPage: true })
})

test('gujarati and hindi login copy renders', async ({ page }) => {
  await page.goto('/login')
  await page.getByTestId('language-switch').selectOption('gu')
  await expect(page.getByRole('heading', { name: 'પ્લેટફોર્મ સાઇન ઇન' })).toBeVisible()
  await page.screenshot({ path: 'e2e/screenshots/login-gujarati.png', fullPage: true })
  await page.getByTestId('language-switch').selectOption('hi')
  await expect(page.getByRole('heading', { name: 'प्लेटफ़ॉर्म साइन इन' })).toBeVisible()
  await page.screenshot({ path: 'e2e/screenshots/login-hindi.png', fullPage: true })
})

test('protected shell, unavailable metrics, and blocked action', async ({ page }) => {
  await signedIn(page)
  await page.setViewportSize({ width: 1440, height: 900 })
  await page.goto('/')
  await expect(page.getByRole('heading', { name: 'Platform overview' })).toBeVisible()
  await expect(page.getByTestId('revenue-unavailable')).toBeVisible()
  await expect(page.getByText('1', { exact: true })).toBeVisible()
  await page.screenshot({ path: 'e2e/screenshots/dashboard-light-desktop.png', fullPage: true })
  await page.getByTestId('theme-switch').selectOption('dark')
  await page.screenshot({ path: 'e2e/screenshots/dashboard-dark-desktop.png', fullPage: true })
  await page.getByRole('button', { name: 'Coming soon' }).click()
  await page.getByRole('link', { name: 'FASTag providers' }).click()
  await expect(page.getByRole('link', { name: 'Go to overview' })).toBeVisible()
  await expect(page.locator('main').getByRole('button', { name: /blocked|later phase/i })).toHaveCount(0)
  await page.screenshot({ path: 'e2e/screenshots/blocked-fastag.png', fullPage: true })
})

test('companies list and mobile drawer', async ({ page }) => {
  await signedIn(page)
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto('/companies')
  await expect(page.getByRole('link', { name: 'Foundation Transport' })).toBeVisible()
  await page.getByRole('button', { name: 'Menu' }).click()
  await expect(page.getByRole('navigation', { name: 'Menu' })).toBeVisible()
  await page.screenshot({ path: 'e2e/screenshots/companies-mobile.png', fullPage: true })
})

test('logged-out visit to companies returns to login', async ({ page }) => {
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
  await page.route('**/api/v1/me/preferences', (route) => route.fulfill({ json: { success: true, data: { user: session.data.user } } }))
  await page.route('**/api/v1/platform/notifications/unread-count', (route) => route.fulfill({ json: { success: true, data: { unread_count: 0 } } }))
  await page.route('**/api/v1/platform/audit-events**', (route) => route.fulfill({ json: { success: true, data: { audit_events: [] }, meta: { page: 1, per_page: 25, total: 0 } } }))
  await page.route('**/api/v1/auth/platform/session', (route) =>
    route.fulfill({ status: 401, json: { success: false, error: { code: 'unauthenticated', message: 'Authentication required.' } } }),
  )
  await page.goto('/companies')
  await expect(page.getByRole('heading', { name: 'Platform sign in' })).toBeVisible()
})

test('non-platform session is access denied', async ({ page }) => {
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
  await page.route('**/api/v1/me/preferences', (route) => route.fulfill({ json: { success: true, data: { user: session.data.user } } }))
  await page.route('**/api/v1/platform/notifications/unread-count', (route) => route.fulfill({ json: { success: true, data: { unread_count: 0 } } }))
  await page.route('**/api/v1/platform/audit-events**', (route) => route.fulfill({ json: { success: true, data: { audit_events: [] }, meta: { page: 1, per_page: 25, total: 0 } } }))
  await page.route('**/api/v1/auth/platform/session', (route) =>
    route.fulfill({
      json: {
        success: true,
        data: {
          mfa_satisfied: true,
          user: { ...session.data.user, is_platform_admin: false, platform_role: null },
        },
      },
    }),
  )
  await page.goto('/')
  await expect(page.getByRole('heading', { name: 'You do not have platform access.' })).toBeVisible()
})
