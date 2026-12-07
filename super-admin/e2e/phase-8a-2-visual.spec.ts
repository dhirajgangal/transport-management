import { mkdirSync, writeFileSync } from 'node:fs'
import path from 'node:path'
import { pathToFileURL } from 'node:url'
import { expect, test, type Page } from '@playwright/test'

const outDir = path.join('e2e', 'screenshots', 'phase-8a-2')
const kitLight = path.resolve('..', 'TransportPro_Super_Admin_UI_V2_1', 'screens', 'light')
const kitDark = path.resolve('..', 'TransportPro_Super_Admin_UI_V2_1', 'screens', 'dark')

const session = {
  success: true,
  data: {
    mfa_satisfied: true,
    user: {
      id: 1,
      name: 'Platform Admin',
      email: 'admin@transportpro.test',
      mobile: '9000000001',
      locale: 'en',
      preferred_theme: 'light',
      status: 'active',
      is_platform_admin: true,
      platform_role: 'super_admin',
      mfa_enabled: true,
      last_login_at: '2026-11-25T08:00:00Z',
    },
  },
}

const companies = [
  { id: 7, uuid: '00000000-0000-4000-8000-000000000007', name: 'Foundation Transport', code: 'FOUND001', status: 'active', timezone: 'Asia/Kolkata', currency: 'INR', contact_name: 'Asha Patel', contact_mobile: '9000000000', contact_email: 'asha@example.test', city: 'Ahmedabad', address: 'CG Road', has_logo: false, suspended_at: null, suspended_reason: null },
  { id: 8, uuid: '00000000-0000-4000-8000-000000000008', name: 'Cedar Transport', code: 'CEDAR008', status: 'trial', timezone: 'Asia/Kolkata', currency: 'INR', contact_name: 'Ravi Shah', contact_mobile: '9000000002', contact_email: 'ravi@example.test', city: 'Surat', address: null, has_logo: false, suspended_at: null, suspended_reason: null },
  { id: 9, uuid: '00000000-0000-4000-8000-000000000009', name: 'Maple Roadways', code: 'MAPLE009', status: 'suspended', timezone: 'Asia/Kolkata', currency: 'INR', contact_name: 'Neel Desai', contact_mobile: '9000000003', contact_email: 'neel@example.test', city: 'Rajkot', address: null, has_logo: false, suspended_at: '2026-11-01T00:00:00Z', suspended_reason: 'Billing review', has_logo_note: null },
]

const plans = [
  {
    id: 4,
    uuid: '00000000-0000-4000-8000-000000000004',
    code: 'PHASE8A',
    name: 'Phase 8A sample',
    description: 'Sample growth plan',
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
      price_yearly: '6100.00',
      trial_enabled: true,
      trial_days: 14,
      limit_vehicles: 60,
      limit_drivers: 2,
      limit_users: 25,
      limit_storage_bytes: null,
      feature_codes: ['vehicles.manage', 'drivers.manage'],
      is_current: true,
      effective_from: '2026-11-25T12:00:00Z',
    },
    versions: [
      { id: 8, saas_plan_id: 4, version_number: 1, currency: 'INR', price_monthly: '499.50', price_yearly: null, trial_enabled: false, trial_days: null, limit_vehicles: 40, limit_drivers: null, limit_users: null, limit_storage_bytes: null, feature_codes: ['vehicles.manage'], is_current: false, effective_from: '2026-10-01T00:00:00Z', effective_to: '2026-11-25T12:00:00Z' },
      { id: 9, saas_plan_id: 4, version_number: 2, currency: 'INR', price_monthly: '610.00', price_yearly: '6100.00', trial_enabled: true, trial_days: 14, limit_vehicles: 60, limit_drivers: 2, limit_users: 25, limit_storage_bytes: null, feature_codes: ['vehicles.manage', 'drivers.manage'], is_current: true, effective_from: '2026-11-25T12:00:00Z' },
    ],
  },
  {
    id: 5,
    uuid: '00000000-0000-4000-8000-000000000005',
    code: 'STARTER',
    name: 'Starter sample',
    description: null,
    status: 'active',
    sort_order: 90,
    created_by: 1,
    updated_by: 1,
    created_at: '2026-11-20T12:00:00Z',
    updated_at: '2026-11-20T12:00:00Z',
    current_version: {
      id: 11,
      saas_plan_id: 5,
      version_number: 1,
      currency: 'INR',
      price_monthly: '199.00',
      price_yearly: null,
      trial_enabled: false,
      trial_days: null,
      limit_vehicles: 10,
      limit_drivers: null,
      limit_users: 5,
      limit_storage_bytes: null,
      feature_codes: ['vehicles.manage'],
      is_current: true,
      effective_from: '2026-11-20T12:00:00Z',
    },
    versions: [],
  },
]

const features = [
  { code: 'vehicles.manage', name: 'Vehicles', description: 'Vehicle records', module_group: 'fleet', availability: 'available', is_active: true, operational: true },
  { code: 'drivers.manage', name: 'Drivers', description: 'Driver records', module_group: 'fleet', availability: 'available', is_active: true, operational: true },
  { code: 'fastag.auto_sync', name: 'FASTag auto sync', description: null, module_group: 'fastag', availability: 'planned', is_active: true, operational: false },
  { code: 'fastag.sync.synthetic', name: 'Synthetic FASTag', description: null, module_group: 'fastag', availability: 'available', is_active: true, operational: true },
]

async function signedIn(page: Page) {
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
  await page.route('**/api/v1/platform/notifications/unread-count', (route) => route.fulfill({ json: { success: true, data: { unread_count: 0 } } }))
  await page.route('**/api/v1/platform/audit-events**', (route) => route.fulfill({ json: { success: true, data: { audit_events: [] }, meta: { page: 1, per_page: 25, total: 0 } } }))
  await page.route('**/api/v1/auth/platform/session', (route) => route.fulfill({ json: session }))
  await page.route('**/api/v1/me/preferences', (route) => route.fulfill({ json: { success: true, data: { user: session.data.user } } }))
  await page.route('**/api/v1/health', (route) =>
    route.fulfill({
      json: { success: true, data: { service: 'TransportPro API', version: 'v1', environment: 'testing', status: 'ok', timestamp: '2026-11-25T00:00:00Z' } },
    }),
  )
  await page.route('**/api/v1/platform/dashboard**', (route) =>
    route.fulfill({ status: 503, json: { success: false, error: { code: 'unavailable', message: 'Unavailable.' } } }),
  )
  await page.route('**/api/v1/platform/company-status-counts', (route) => route.fulfill({ json: { success: true, data: { companies: { total: companies.length } } } }))
  await page.route('**/api/v1/platform/saas/company-summaries**', (route) => route.fulfill({ json: { success: true, data: { summaries: [] } } }))
  await page.route('**/api/v1/auth/platform/mfa/recovery-codes', (route) => route.fulfill({ json: { success: true, data: { remaining: 8, total: 8, generated_at: '2026-11-25T00:00:00Z' } } }))
  await page.route('**/api/v1/platform/saas/companies/*/subscription', (route) =>
    route.fulfill({ status: 404, json: { success: false, error: { code: 'not_found', message: 'No subscription.' } } }),
  )
  await page.route('**/api/v1/platform/saas/companies/*/complimentary', (route) => route.fulfill({
    json: { success: true, data: { company: { id: 7, name: 'Foundation Transport', status: 'trial' }, access_type: 'none', current_is_complimentary: false, history: [], approved_features: [], unpaid_invoices: 0 } },
  }))
  await page.route('**/api/v1/platform/companies**', (route) => {
    const id = companies.find((company) => route.request().url().includes(`/companies/${company.id}`))
    if (id) return route.fulfill({ json: { success: true, data: { company: id } } })
    return route.fulfill({
      json: { success: true, data: { companies }, meta: { page: 1, per_page: 20, total: companies.length } },
    })
  })
  await page.route('**/api/v1/platform/saas/plans**', (route) => route.fulfill({ json: { success: true, data: { plans } } }))
  await page.route('**/api/v1/platform/saas/features**', (route) => route.fulfill({ json: { success: true, data: { features } } }))
}

async function awaitingMfa(page: Page) {
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
  await page.route('**/api/v1/auth/platform/session', (route) => route.fulfill({ json: { success: true, data: { ...session.data, mfa_satisfied: false } } }))
}

async function signedOut(page: Page) {
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
  await page.route('**/api/v1/auth/platform/session', (route) =>
    route.fulfill({ status: 401, json: { success: false, error: { code: 'unauthenticated', message: 'Authentication required.' } } }),
  )
}

async function settle(page: Page) {
  await page.evaluate(() => document.fonts.ready)
  await page.waitForFunction(() => [...document.images].every((image) => image.complete))
  await expect(page.locator('.animate-pulse')).toHaveCount(0)
}

async function shot(page: Page, name: string, fullPage = false) {
  mkdirSync(outDir, { recursive: true })
  await page.screenshot({ path: path.join(outDir, name), fullPage })
}

async function noDocumentOverflow(page: Page) {
  const size = await page.evaluate(() => ({
    scrollWidth: document.documentElement.scrollWidth,
    clientWidth: document.documentElement.clientWidth,
  }))
  expect(size.scrollWidth).toBeLessThanOrEqual(size.clientWidth + 1)
}

async function compare(page: Page, name: string, referenceFile: string, actualFile: string, kitDir: string) {
  const htmlPath = path.join(outDir, `${name}.html`)
  const reference = pathToFileURL(path.join(kitDir, referenceFile)).href
  const actual = pathToFileURL(path.resolve(outDir, actualFile)).href
  writeFileSync(
    htmlPath,
    `<!doctype html><meta charset="utf-8"><title>${name}</title><style>body{margin:0;display:grid;grid-template-columns:1fr 1fr;gap:8px;background:#0f172a;color:#fff;font:14px/1.4 sans-serif}figure{margin:0}figcaption{padding:8px}img{width:100%;height:auto;background:#fff}</style><figure><figcaption>Reference</figcaption><img id="reference" src="${reference}"></figure><figure><figcaption>Implementation</figcaption><img id="actual" src="${actual}"></figure>`,
  )
  await page.setViewportSize({ width: 1600, height: 1000 })
  await page.goto(pathToFileURL(path.resolve(htmlPath)).href)
  await page.waitForFunction(() => {
    const images = [...document.querySelectorAll('img')]
    return images.length === 2 && images.every((image) => image.complete && image.naturalWidth > 0)
  })
  await page.screenshot({ path: path.join(outDir, `${name}-comparison.png`) })
  await page.setViewportSize({ width: 1440, height: 900 })
}

test('phase 8A.2 reference comparison shots', async ({ page }) => {
  test.setTimeout(300_000)
  mkdirSync(outDir, { recursive: true })
  await page.setViewportSize({ width: 1440, height: 900 })
  await signedOut(page)

  await page.goto('/login')
  await expect(page.getByRole('heading', { name: 'Platform sign in' })).toBeVisible()
  await settle(page)
  await shot(page, 'login-light.png')
  await page.getByTestId('theme-switch').selectOption('dark')
  await expect(page.locator('html')).toHaveClass(/dark/)
  await expect(page.getByLabel('Email or mobile')).toHaveCSS('color', 'rgb(244, 248, 253)')
  const darkField = await page.getByLabel('Email or mobile').evaluate((element) => getComputedStyle(element).backgroundColor)
  expect(darkField).toBe('rgb(19, 40, 63)')
  await shot(page, 'login-dark.png')
  await awaitingMfa(page)
  await page.goto('/mfa')
  await expect(page.getByRole('heading', { name: 'Two-step verification' })).toBeVisible()
  await expect(page.locator('html')).toHaveClass(/dark/)
  await settle(page)
  await shot(page, 'mfa-dark.png')
  await page.goto('/access-denied')
  await expect(page.getByRole('heading', { name: 'You do not have platform access.' })).toBeVisible()
  await expect(page.getByRole('navigation')).toHaveCount(0)
  await expect(page.locator('html')).toHaveClass(/dark/)
  await shot(page, 'access-denied-dark.png')
  await signedOut(page)
  await page.goto('/login')
  await page.getByTestId('theme-switch').selectOption('light')
  await expect(page.getByText('પ્લેટફોર્મ સારાંશ')).toHaveCount(0)
  await page.getByTestId('language-switch').selectOption('hi')
  await expect(page.getByRole('heading', { name: 'प्लेटफ़ॉर्म साइन इन' })).toBeVisible()
  await expect(page.getByText('સુપર એડમિન લૉગિન')).toHaveCount(0)
  await page.getByTestId('language-switch').selectOption('en')

  await awaitingMfa(page)
  await page.goto('/mfa')
  await expect(page.getByRole('heading', { name: 'Two-step verification' })).toBeVisible()
  await settle(page)
  await shot(page, 'mfa-light.png')
  await page.goto('/access-denied')
  await expect(page.getByRole('heading', { name: 'You do not have platform access.' })).toBeVisible()
  await expect(page.getByRole('navigation')).toHaveCount(0)
  await shot(page, 'access-denied-light.png')
  await page.emulateMedia({ colorScheme: 'dark' })
  await page.goto('/missing-phase-8a-2')
  await expect(page.getByRole('heading', { name: 'This page does not exist.' })).toBeVisible()
  await shot(page, 'not-found-light.png')
  await page.emulateMedia({ colorScheme: 'light' })

  await signedIn(page)
  await page.goto('/')
  await expect(page.getByRole('heading', { name: 'Platform overview' })).toBeVisible()
  await expect(page.getByText('3', { exact: true })).toBeVisible()
  await expect(page.getByText('A growth series is not available yet.')).toHaveCount(2)
  await expect(page.getByText('Jun', { exact: true })).toHaveCount(0)
  await settle(page)
  const sidebar = await page.locator('aside').first().boundingBox()
  expect(sidebar?.width).toBeGreaterThan(240)
  expect(sidebar?.width).toBeLessThan(245)
  const navScroll = await page.locator('aside nav').evaluate((element) => ({
    overflowY: getComputedStyle(element).overflowY,
    scrollbarWidth: getComputedStyle(element).scrollbarWidth,
  }))
  expect(navScroll.overflowY).toBe('auto')
  expect(navScroll.scrollbarWidth).toBe('thin')
  await shot(page, 'dashboard-light.png')
  await page.getByRole('button', { name: 'Coming soon' }).click()
  const fleet = page.getByRole('link', { name: 'Fleet & trip analytics' })
  // Whether this label overflows depends on the platform's font, so narrow it before checking the tooltip.
  const fleetClipped = await fleet.locator('[data-nav-label]').evaluate((element: HTMLElement) => {
    element.style.width = '4rem'
    return getComputedStyle(element).textOverflow === 'ellipsis' && element.scrollWidth > element.clientWidth + 1
  })
  expect(fleetClipped).toBe(true)
  await fleet.hover()
  await expect(page.getByRole('tooltip')).toContainText('Fleet & trip analytics')
  await fleet.focus()
  await expect(page.getByRole('tooltip')).toContainText('Fleet & trip analytics')
  await page.getByRole('button', { name: 'Menu' }).focus()
  await expect(page.getByRole('tooltip')).toHaveCount(0)
  await page.getByRole('button', { name: 'Menu' }).click()
  await page.getByRole('link', { name: 'Overview' }).focus()
  await expect(page.getByRole('tooltip')).toHaveText('Overview')
  await page.getByRole('button', { name: 'Menu' }).click()
  await expect(page.getByRole('tooltip')).toHaveCount(0)
  const viewport = page.viewportSize()
  const dashboardShot = await page.screenshot()
  expect(viewport?.width).toBe(1440)
  expect(viewport?.height).toBe(900)
  expect(dashboardShot.readUInt32BE(16)).toBe(1440)
  expect(dashboardShot.readUInt32BE(20)).toBe(900)
  await shot(page, 'dashboard-light-full.png', true)
  await page.getByTestId('theme-switch').selectOption('dark')
  await expect(page.locator('html')).toHaveClass(/dark/)
  await expect(page.getByRole('button', { name: 'Log out' })).toHaveCSS('color', 'rgb(244, 248, 253)')
  await shot(page, 'dashboard-dark.png')
  await page.getByTestId('theme-switch').selectOption('light')
  await page.getByTestId('language-switch').selectOption('hi')
  await expect(page.getByText('પ્લેટફોર્મ સારાંશ')).toHaveCount(0)
  await page.getByTestId('language-switch').selectOption('en')

  for (const width of [390, 768, 1024, 1440]) {
    await page.setViewportSize({ width, height: 900 })
    await page.goto('/')
    await expect(page.getByRole('heading', { name: 'Platform overview' })).toBeVisible()
    await expect(page.getByText('3', { exact: true })).toBeVisible()
    await noDocumentOverflow(page)
    await shot(page, `dashboard-${width}.png`)
  }
  await page.setViewportSize({ width: 390, height: 844 })
  await page.getByRole('button', { name: 'Menu' }).click()
  await expect(page.getByRole('navigation', { name: 'Menu' })).toBeVisible()
  const mobileScroll = await page.getByTestId('mobile-nav').evaluate((element) => getComputedStyle(element).scrollbarWidth)
  expect(mobileScroll).toBe('thin')
  await page.getByRole('button', { name: 'Close' }).last().click()
  await expect(page.getByRole('navigation', { name: 'Menu' })).toBeHidden()
  await page.setViewportSize({ width: 1440, height: 900 })

  await page.goto('/companies')
  await expect(page.getByRole('heading', { level: 1, name: 'Companies' })).toBeVisible()
  await expect(page.getByRole('link', { name: 'Foundation Transport' })).toBeVisible()
  await expect(page.getByRole('link', { name: 'Cedar Transport' })).toBeVisible()
  await settle(page)
  await shot(page, 'companies-light.png')
  await page.getByTestId('theme-switch').selectOption('dark')
  await shot(page, 'companies-dark.png')
  await page.getByTestId('theme-switch').selectOption('light')

  await page.goto('/companies/new')
  await expect(page.getByRole('heading', { name: 'Company identity' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Initial owner and plan' })).toBeVisible()
  const identity = await page.getByRole('heading', { name: 'Company identity' }).boundingBox()
  const owner = await page.getByRole('heading', { name: 'Initial owner and plan' }).boundingBox()
  expect(identity && owner && identity.x < owner.x).toBeTruthy()
  await shot(page, 'company-create-light.png')
  await page.getByTestId('theme-switch').selectOption('dark')
  await expect(page.locator('html')).toHaveClass(/dark/)
  const nameField = page.getByRole('textbox', { name: 'Name', exact: true })
  await expect(nameField).toHaveCSS('color', 'rgb(244, 248, 253)')
  const nameBackground = await nameField.evaluate((element) => getComputedStyle(element).backgroundColor)
  expect(nameBackground).toBe('rgb(19, 40, 63)')
  await shot(page, 'company-create-dark.png')
  await page.getByTestId('theme-switch').selectOption('light')
  for (const width of [390, 768, 1024, 1440]) {
    await page.setViewportSize({ width, height: 900 })
    await expect(page.getByRole('heading', { name: 'Company identity' })).toBeVisible()
    await noDocumentOverflow(page)
    await shot(page, `company-create-${width}.png`)
  }
  await page.setViewportSize({ width: 390, height: 844 })
  await expect(page.getByRole('button', { name: 'Menu' })).toBeVisible()
  await expect(page.getByTestId('theme-switch')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Log out' })).toBeVisible()
  await page.setViewportSize({ width: 1440, height: 900 })

  await page.goto('/companies/7')
  await expect(page.getByRole('heading', { name: 'Foundation Transport' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Company profile' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Service and access' })).toBeVisible()
  await settle(page)
  await shot(page, 'company-detail-light.png')
  await page.getByRole('button', { name: 'Suspend' }).click()
  await expect(page.getByTestId('suspend-dialog')).toBeVisible()
  await shot(page, 'company-suspend-light.png')
  await page.getByRole('button', { name: 'Cancel' }).click()
  await page.getByTestId('theme-switch').selectOption('dark')
  await shot(page, 'company-detail-dark.png')
  await page.getByRole('button', { name: 'Suspend' }).click()
  await expect(page.getByTestId('suspend-dialog')).toBeVisible()
  await shot(page, 'company-suspend-dark.png')
  await page.getByRole('button', { name: 'Cancel' }).click()
  await page.getByTestId('theme-switch').selectOption('light')

  await page.goto('/plans')
  await expect(page.getByRole('heading', { level: 1, name: 'Plans & pricing' })).toBeVisible()
  await expect(page.getByText('Starter sample')).toBeVisible()
  await settle(page)
  await shot(page, 'plans-light.png')
  await page.getByTestId('theme-switch').selectOption('dark')
  await shot(page, 'plans-dark.png')
  await page.getByTestId('theme-switch').selectOption('light')

  await page.goto('/plans/new')
  await expect(page.getByRole('heading', { name: 'Plan basics' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Resource limits' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Entitlements' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Version history' })).toHaveCount(0)
  await expect(page.getByTestId('save-plan')).toBeVisible()
  await shot(page, 'plan-create-light.png')
  await page.getByLabel('Monthly price').fill('499.50')
  await page.getByLabel('Name', { exact: true }).fill('Northline')
  await expect(page.getByText('fleet', { exact: true })).toBeVisible()
  await page.getByTestId('feature-vehicles.manage').getByRole('checkbox').check()
  await expect(page.getByTestId('feature-fastag.auto_sync').getByRole('checkbox')).toBeDisabled()
  await expect(page.getByLabel('Driver limit')).toHaveAttribute('placeholder', 'Unlimited')
  await expect(page.getByLabel('Monthly price')).toHaveValue('499.50')
  await page.getByTestId('theme-switch').selectOption('dark')
  await shot(page, 'plan-create-dark.png')
  await page.getByTestId('theme-switch').selectOption('light')
  for (const width of [390, 768, 1024, 1440]) {
    await page.setViewportSize({ width, height: 900 })
    await expect(page.getByRole('heading', { name: 'Plan basics' })).toBeVisible()
    await noDocumentOverflow(page)
  }
  await page.setViewportSize({ width: 1440, height: 900 })

  await page.goto('/plans/4')
  await expect(page.getByText('Phase 8A sample · ')).toBeVisible()
  await expect(page.getByLabel('Monthly price')).toHaveValue('610.00')
  await expect(page.getByLabel('Yearly price')).toHaveValue('6100.00')
  await expect(page.getByLabel('Trial days')).toHaveValue('14')
  await expect(page.getByTestId('feature-vehicles.manage').getByRole('checkbox')).toBeChecked()
  await expect(page.getByTestId('feature-drivers.manage').getByRole('checkbox')).toBeChecked()
  await expect(page.getByTestId('version-history')).toContainText('499.50')
  await shot(page, 'plan-detail-light.png')
  await page.getByTestId('theme-switch').selectOption('dark')
  await shot(page, 'plan-detail-dark.png')
  await page.getByTestId('theme-switch').selectOption('light')

  await page.goto('/features')
  await expect(page.getByRole('heading', { level: 1, name: 'Feature catalog' })).toBeVisible()
  await expect(page.getByTestId('catalog-fastag.auto_sync')).toBeVisible()
  await expect(page.getByTestId('catalog-fastag.auto_sync')).toContainText('Not a customer benefit')
  await shot(page, 'features-light.png')
  await page.getByTestId('theme-switch').selectOption('dark')
  await shot(page, 'features-dark.png')
  await page.getByTestId('theme-switch').selectOption('light')

  await page.goto('/profile')
  await expect(page.getByRole('heading', { level: 1, name: 'Profile' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Personal information' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Security' })).toBeVisible()
  await shot(page, 'profile-light.png')
  await page.getByTestId('theme-switch').selectOption('dark')
  await shot(page, 'profile-dark.png')
  await page.getByTestId('theme-switch').selectOption('light')

  await page.goto('/blocked/fastag-providers')
  await expect(page.getByRole('link', { name: 'Go to overview' })).toBeVisible()
  await expect(page.locator('main').getByRole('button', { name: /blocked|later phase/i })).toHaveCount(0)
  await shot(page, 'blocked-light.png')
  await page.goto('/later/subscriptions')
  await expect(page.getByRole('link', { name: 'Go to overview' })).toBeVisible()
  await expect(page.locator('main').getByRole('button', { name: /blocked|later phase/i })).toHaveCount(0)
  await shot(page, 'deferred-light.png')
  await page.getByTestId('theme-switch').selectOption('dark')
  await expect(page.locator('html')).toHaveClass(/dark/)
  await shot(page, 'deferred-dark.png')
  await page.goto('/blocked/fastag-providers')
  await expect(page.getByRole('link', { name: 'Go to overview' })).toBeVisible()
  await expect(page.locator('main').getByRole('button', { name: /blocked|later phase/i })).toHaveCount(0)
  await shot(page, 'blocked-dark.png')
  await page.goto('/missing-phase-8a-2')
  await expect(page.getByRole('heading', { name: 'This page does not exist.' })).toBeVisible()
  await shot(page, 'not-found-dark.png')
  await page.goto('/')
  await page.getByTestId('theme-switch').selectOption('light')

  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto('/companies')
  await expect(page.getByRole('link', { name: 'Foundation Transport' })).toBeVisible()
  await settle(page)
  const tableScroll = await page.locator('.table-scroll').evaluate((element) => ({
    scrollWidth: element.scrollWidth,
    clientWidth: element.clientWidth,
  }))
  // Rows are cards on a phone, so the table does not scroll sideways.
  expect(tableScroll.scrollWidth).toBeLessThanOrEqual(tableScroll.clientWidth + 1)
  await shot(page, 'companies-mobile.png')
  for (const width of [390, 768, 1024, 1440]) {
    await page.setViewportSize({ width, height: 900 })
    await expect(page.getByRole('link', { name: 'Foundation Transport' })).toBeVisible()
    await noDocumentOverflow(page)
    await shot(page, `companies-${width}.png`)
  }
  await page.setViewportSize({ width: 1440, height: 900 })

  const pairs: Array<[string, string, string, string]> = [
    ['login-light', 'login.png', 'login-light.png', kitLight],
    ['login-dark', 'login.png', 'login-dark.png', kitDark],
    ['mfa-light', 'mfa.png', 'mfa-light.png', kitLight],
    ['mfa-dark', 'mfa.png', 'mfa-dark.png', kitDark],
    ['access-denied-dark', 'access-denied.png', 'access-denied-dark.png', kitDark],
    ['dashboard-light', 'dashboard.png', 'dashboard-light.png', kitLight],
    ['dashboard-dark', 'dashboard.png', 'dashboard-dark.png', kitDark],
    ['companies-light', 'companies.png', 'companies-light.png', kitLight],
    ['companies-dark', 'companies.png', 'companies-dark.png', kitDark],
    ['company-create-light', 'company-create.png', 'company-create-light.png', kitLight],
    ['company-create-dark', 'company-create.png', 'company-create-dark.png', kitDark],
    ['company-detail-light', 'company-detail.png', 'company-detail-light.png', kitLight],
    ['company-detail-dark', 'company-detail.png', 'company-detail-dark.png', kitDark],
    ['plans-light', 'plans.png', 'plans-light.png', kitLight],
    ['plans-dark', 'plans.png', 'plans-dark.png', kitDark],
    ['plan-create-light', 'plan-editor.png', 'plan-create-light.png', kitLight],
    ['plan-create-dark', 'plan-editor.png', 'plan-create-dark.png', kitDark],
    ['plan-detail-light', 'plan-editor.png', 'plan-detail-light.png', kitLight],
    ['plan-detail-dark', 'plan-editor.png', 'plan-detail-dark.png', kitDark],
    ['features-light', 'feature-matrix.png', 'features-light.png', kitLight],
    ['features-dark', 'feature-matrix.png', 'features-dark.png', kitDark],
    ['profile-light', 'profile.png', 'profile-light.png', kitLight],
    ['profile-dark', 'profile.png', 'profile-dark.png', kitDark],
    ['access-denied-light', 'access-denied.png', 'access-denied-light.png', kitLight],
  ]
  for (const [name, referenceFile, actualFile, kitDir] of pairs) {
    await compare(page, name, referenceFile, actualFile, kitDir)
  }
})

test('approved light baseline login-light', async ({ page }) => {
  test.setTimeout(60_000)
  await page.setViewportSize({ width: 1440, height: 900 })
  await page.goto('/login')
  await expect(page.getByRole('heading', { name: 'Platform sign in' })).toBeVisible()
  await settle(page)
  await expect(page).toHaveScreenshot('login-light.png', { animations: 'disabled', caret: 'hide' })
})

// The dashboard baseline shows the approved page with figures. Other tests keep the unavailable state.
const dashboardFigures = {
  success: true,
  data: {
    period: { from: '2026-06-01', to: '2026-11-26', timezone: 'Asia/Kolkata' },
    companies: { total: 6, active: 4, trial: 1, suspended: 1, expired: 0, new_in_period: 6 },
    subscriptions: { entity: 'current_subscription', active: 3, trial: 1, expired: 0, suspended: 1, past_due: 0, pending_payment: 0, cancelled: 0, none: 0, complimentary: 1, lifetime: 1 },
    upcoming_period_expirations: { within_days: 30, count: 1, rows: [{ company_id: 7, company_name: 'Foundation Transport', subscription_id: 3, plan_name: 'Starter sample', kind: 'period_expiry', ends_at: '2026-12-06T00:00:00Z', automatic_renewal: false }] },
    automatic_renewals: { available: false },
    growth: { basis: 'current_subscriptions_started_at', available: true, has_activity: true, points: [{ month: '2026-08', count: 1 }, { month: '2026-09', count: 2 }, { month: '2026-10', count: 1 }, { month: '2026-11', count: 2 }] },
    revenue: { definition: 'snapshot', excluded_unpriced_active: 0, contracted_mrr: [{ currency: 'INR', amount: '599.50' }], verified_payments: [{ currency: 'INR', amount: '25.00' }], failed_payments: [], synthetic_payments: [], pending_invoices: [], outstanding_invoices: [] },
    runtime: { live_gateway_enabled: false, automatic_renewal_charges_enabled: false, test_provider: 'test' },
  },
}

const baselineCandidates: Array<{ name: string; path: string; heading: string; signedInPage: boolean; prepare?: 'create-preview' | 'detail-filled' }> = [
  { name: 'mfa-light', path: '/mfa', heading: 'Two-step verification', signedInPage: false },
  { name: 'access-denied-light', path: '/access-denied', heading: 'You do not have platform access.', signedInPage: false },
  { name: 'dashboard-light', path: '/', heading: 'Platform overview', signedInPage: true },
  { name: 'companies-light', path: '/companies', heading: 'Companies', signedInPage: true },
  { name: 'company-create-light', path: '/companies/new', heading: 'Create company', signedInPage: true },
  { name: 'company-detail-light', path: '/companies/7', heading: 'Foundation Transport', signedInPage: true },
  { name: 'plans-light', path: '/plans', heading: 'Plans & pricing', signedInPage: true },
  { name: 'plan-create-light', path: '/plans/new', heading: 'Plan editor', signedInPage: true },
  { name: 'plan-create-preview', path: '/plans/new', heading: 'Plan editor', signedInPage: true, prepare: 'create-preview' },
  { name: 'plan-detail-light', path: '/plans/4', heading: 'Plan editor', signedInPage: true },
  { name: 'plan-detail-preview', path: '/plans/4', heading: 'Plan editor', signedInPage: true, prepare: 'detail-filled' },
  { name: 'features-light', path: '/features', heading: 'Feature catalog', signedInPage: true },
  { name: 'profile-light', path: '/profile', heading: 'Profile', signedInPage: true },
]

for (const candidate of baselineCandidates) {
  test(`approved light baseline ${candidate.name}`, async ({ page }) => {
    test.setTimeout(60_000)
    await page.setViewportSize({ width: 1440, height: 900 })
    if (candidate.signedInPage) await signedIn(page)
    if (candidate.path === '/mfa') await awaitingMfa(page)
    if (candidate.name === 'dashboard-light') await page.route('**/api/v1/platform/dashboard**', (route) => route.fulfill({ json: dashboardFigures }))
    await page.goto(candidate.path)
    await expect(page.getByRole('heading', { level: 1, name: candidate.heading })).toBeVisible()
    if (candidate.prepare === 'create-preview') {
      await page.getByLabel('Monthly price').fill('499.50')
      await page.getByTestId('feature-vehicles.manage').getByRole('checkbox').check()
      await page.getByLabel('Name', { exact: true }).fill('Northline')
      await expect(page.getByLabel('Monthly price')).toHaveValue('499.50')
    } else if (candidate.prepare === 'detail-filled') {
      await expect(page.getByLabel('Monthly price')).toHaveValue('610.00')
    }
    await settle(page)
    await expect(page).toHaveScreenshot(`${candidate.name}.png`, { animations: 'disabled', caret: 'hide' })
  })
}
