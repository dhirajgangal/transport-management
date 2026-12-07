import { expect, test, type Page } from '@playwright/test'

const plan = {
  id: 4,
  uuid: '00000000-0000-4000-8000-000000000004',
  code: 'PHASE8A',
  name: 'Phase 8A sample',
  description: null,
  status: 'active',
  sort_order: 100,
  created_by: 1,
  updated_by: 1,
  created_at: '2026-11-25T12:00:00Z',
  updated_at: '2026-11-25T12:00:00Z',
  current_version: {
    id: 9,
    saas_plan_id: 4,
    version_number: 2,
    currency: 'INR',
    price_monthly: '610.00',
    price_yearly: null,
    trial_enabled: false,
    trial_days: null,
    limit_vehicles: null,
    limit_drivers: 2,
    limit_users: null,
    limit_storage_bytes: null,
    feature_codes: ['vehicles.manage'],
    is_current: true,
    effective_from: '2026-11-25T12:00:00Z',
  },
  versions: [
    {
      id: 8,
      saas_plan_id: 4,
      version_number: 1,
      currency: 'INR',
      price_monthly: '499.50',
      price_yearly: '4990.00',
      trial_enabled: true,
      trial_days: 10,
      limit_vehicles: 3,
      limit_drivers: null,
      limit_users: null,
      limit_storage_bytes: null,
      feature_codes: ['vehicles.manage'],
      is_current: false,
      effective_from: '2026-11-25T11:00:00Z',
      effective_to: '2026-11-25T12:00:00Z',
    },
    {
      id: 9,
      saas_plan_id: 4,
      version_number: 2,
      currency: 'INR',
      price_monthly: '610.00',
      price_yearly: null,
      trial_enabled: false,
      trial_days: null,
      limit_vehicles: null,
      limit_drivers: 2,
      limit_users: null,
      limit_storage_bytes: null,
      feature_codes: ['vehicles.manage'],
      is_current: true,
      effective_from: '2026-11-25T12:00:00Z',
    },
  ],
}

const features = [
  { code: 'vehicles.manage', name: 'Vehicles', description: null, module_group: 'fleet', availability: 'available', is_active: true, operational: true },
  { code: 'fastag.auto_sync', name: 'FASTag live auto sync', description: null, module_group: 'fastag', availability: 'planned', is_active: true, operational: false },
  { code: 'fastag.sync.synthetic', name: 'FASTag synthetic sync', description: null, module_group: 'fastag', availability: 'available', is_active: true, operational: true },
]

async function signedIn(page: Page) {
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
  await page.route('**/api/v1/me/preferences', (route) => route.fulfill({ json: { success: true, data: { user: {} } } }))
  await page.route('**/api/v1/platform/notifications/unread-count', (route) => route.fulfill({ json: { success: true, data: { unread_count: 0 } } }))
  await page.route('**/api/v1/platform/audit-events**', (route) => route.fulfill({ json: { success: true, data: { audit_events: [] }, meta: { page: 1, per_page: 25, total: 0 } } }))
  await page.route('**/api/v1/auth/platform/session', (route) =>
    route.fulfill({
      json: {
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
      },
    }),
  )
  await page.route('**/api/v1/platform/saas/plans', (route) =>
    route.fulfill({ json: { success: true, data: { plans: [plan] } } }),
  )
  await page.route('**/api/v1/platform/saas/features', (route) =>
    route.fulfill({ json: { success: true, data: { features } } }),
  )
}

test('mocked plan list renders prices, history and locked features', async ({ page }) => {
  await signedIn(page)
  await page.setViewportSize({ width: 1440, height: 900 })
  await page.goto('/plans')
  await expect(page.getByRole('heading', { level: 1, name: 'Plans & pricing' })).toBeVisible()
  await expect(page.getByText('₹610.00')).toBeVisible()
  await expect(page.getByText('Unavailable').first()).toBeVisible()
  await page.screenshot({ path: 'e2e/screenshots/plans-light-desktop.png', fullPage: true })
  await page.getByTestId('theme-switch').selectOption('dark')
  await expect(page.locator('html')).toHaveClass(/dark/)
  await page.screenshot({ path: 'e2e/screenshots/plans-dark-desktop.png', fullPage: true })
  await page.getByTestId('language-switch').selectOption('gu')
  await expect(page.getByRole('heading', { level: 1, name: 'સબ્સ્ક્રિપ્શન પ્લાન' })).toBeVisible()
  await page.screenshot({ path: 'e2e/screenshots/plans-gujarati.png', fullPage: true })
  await page.getByTestId('language-switch').selectOption('hi')
  await expect(page.getByRole('heading', { level: 1, name: 'सब्सक्रिप्शन प्लान' })).toBeVisible()
  await page.screenshot({ path: 'e2e/screenshots/plans-hindi.png', fullPage: true })
  await page.setViewportSize({ width: 390, height: 844 })
  await page.screenshot({ path: 'e2e/screenshots/plans-mobile.png', fullPage: true })
  await page.getByTestId('language-switch').selectOption('en')
  await page.goto('/plans/4')
  await expect(page.getByTestId('version-history')).toContainText('499.50')
  await expect(page.getByTestId('version-history')).toContainText('610.00')
  await expect(page.getByTestId('feature-fastag.auto_sync').getByRole('checkbox')).toBeDisabled()
  await expect(page.getByTestId('feature-fastag.sync.synthetic').getByRole('checkbox')).toBeDisabled()
  await expect(page.getByLabel('Driver limit')).toHaveValue('2')
  const vehicles = page.locator('#limit_vehicles')
  await expect(vehicles).toHaveValue('')
  await expect(vehicles).toHaveAttribute('placeholder', 'Unlimited')
})
