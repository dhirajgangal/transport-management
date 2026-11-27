import { createHmac } from 'node:crypto'
import { expect, test, type Page } from '@playwright/test'

const platform = { login: 'e2e-platform@transportpro.test', password: 'password' }

function totp(secret: string): string {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'
  let bits = ''
  for (const char of secret.replace(/=+$/g, '').toUpperCase()) {
    const value = alphabet.indexOf(char)
    if (value < 0) continue
    bits += value.toString(2).padStart(5, '0')
  }
  const bytes: number[] = []
  for (let index = 0; index + 8 <= bits.length; index += 8) bytes.push(Number.parseInt(bits.slice(index, index + 8), 2))
  const counter = Math.floor(Date.now() / 1000 / 30)
  const buffer = Buffer.alloc(8)
  buffer.writeUInt32BE(Math.floor(counter / 2 ** 32), 0)
  buffer.writeUInt32BE(counter >>> 0, 4)
  const hmac = createHmac('sha1', Buffer.from(bytes)).update(buffer).digest()
  const offset = hmac[19] & 0x0f
  const code = ((hmac[offset] & 0x7f) << 24) | (hmac[offset + 1] << 16) | (hmac[offset + 2] << 8) | hmac[offset + 3]
  return String(code % 1_000_000).padStart(6, '0')
}

async function signIn(page: Page, login: string, password = 'password') {
  await page.goto('/login')
  await page.getByLabel('Email or mobile').fill(login)
  await page.getByLabel('Password').fill(password)
  await page.getByRole('button', { name: 'Sign in' }).click()
}

test('company user is rejected by platform login', async ({ page }) => {
  await signIn(page, 'e2e-owner@transportpro.test')
  await expect(page.getByText('Invalid platform credentials.')).toBeVisible()
})

test('platform session lists plans and restores after reload', async ({ page }) => {
  await signIn(page, platform.login)
  await expect(page.getByRole('heading', { name: 'Platform overview' })).toBeVisible()
  await page.goto('/plans')
  await expect(page.getByRole('heading', { level: 1, name: 'Plans & pricing' })).toBeVisible()
  await page.reload()
  await expect(page.getByRole('heading', { level: 1, name: 'Plans & pricing' })).toBeVisible()
})

test('creates a plan, a version, and rejects a planned feature', async ({ page }) => {
  test.setTimeout(120_000)
  const code = `E2E${Date.now().toString().slice(-8)}`
  await signIn(page, platform.login)
  await expect(page.getByRole('heading', { name: 'Platform overview' })).toBeVisible()

  const session = await page.evaluate(async () => {
    const response = await fetch('/api/v1/auth/platform/session', {
      credentials: 'include',
      headers: { Accept: 'application/json' },
    })
    const body = (await response.json()) as { data?: { user?: { email?: string } } }
    return { status: response.status, email: body.data?.user?.email ?? null }
  })
  expect(session.status).toBe(200)
  expect(session.email).toBe(platform.login)

  const companies = await page.evaluate(async () => {
    const response = await fetch('/api/v1/platform/companies?page=1&per_page=1', {
      credentials: 'include',
      headers: { Accept: 'application/json' },
    })
    return response.status
  })
  expect(companies).toBe(200)

  await page.goto('/plans/new')
  await expect(page.getByRole('heading', { name: 'Create plan' })).toBeVisible()
  await page.getByLabel('Name', { exact: true }).fill('Browser plan')
  await page.getByLabel('Code', { exact: true }).fill(code)
  await page.getByRole('tab', { name: 'Pricing' }).click()
  await page.getByLabel('Monthly price').fill('499.50')
  await page.getByLabel('Yearly price').fill('1200.00')
  await page.getByRole('checkbox', { name: 'Free trial' }).check()
  await page.getByLabel('Trial days').fill('9')
  await page.getByLabel('Vehicle limit').fill('4')
  await page.getByRole('tab', { name: 'Entitlements' }).click()
  await expect(page.getByTestId('feature-fastag.auto_sync').getByRole('checkbox')).toBeDisabled()
  await expect(page.getByTestId('feature-fastag.sync.synthetic').getByRole('checkbox')).toBeDisabled()
  await page.getByTestId('feature-vehicles.manage').getByRole('checkbox').check()

  let posts = 0
  let createdStatus = 0
  page.on('response', (response) => {
    if (createdStatus === 0 && response.request().method() === 'POST' && response.url().includes('/api/v1/platform/saas/plans')) {
      createdStatus = response.status()
    }
  })
  await page.route('**/api/v1/platform/saas/plans', async (route) => {
    if (route.request().method() === 'POST') {
      posts += 1
      await new Promise((resolve) => setTimeout(resolve, 800))
    }
    await route.continue()
  })
  const save = page.getByTestId('save-plan')
  await save.click()
  await expect(save).toBeDisabled()
  await expect(page.getByRole('heading', { name: 'Browser plan' })).toBeVisible()
  expect(posts).toBe(1)
  expect(createdStatus).toBe(201)

  await page.getByRole('tab', { name: 'Pricing' }).click()
  await page.getByLabel('Monthly price').fill('610.25')
  await page.getByTestId('save-version').click()
  await page.getByRole('button', { name: 'Confirm' }).click()
  await page.getByRole('tab', { name: 'Version history' }).click()
  await expect(page.getByTestId('version-history')).toContainText('499.50')
  await expect(page.getByTestId('version-history')).toContainText('610.25')
  await expect(page.getByText('Historical')).toBeVisible()

  await page.setViewportSize({ width: 1440, height: 900 })
  await page.screenshot({ path: 'e2e/screenshots/plans-api-light-desktop.png', fullPage: true })
  await page.getByTestId('theme-switch').selectOption('dark')
  await page.screenshot({ path: 'e2e/screenshots/plans-api-dark-desktop.png', fullPage: true })
  await page.getByTestId('theme-switch').selectOption('light')
  await page.getByTestId('language-switch').selectOption('gu')
  await expect(page.getByRole('heading', { name: 'આવૃત્તિ ઇતિહાસ' })).toBeVisible()
  await page.screenshot({ path: 'e2e/screenshots/plans-api-gujarati.png', fullPage: true })
  await page.getByTestId('language-switch').selectOption('hi')
  await expect(page.getByRole('heading', { name: 'संस्करण इतिहास' })).toBeVisible()
  await page.screenshot({ path: 'e2e/screenshots/plans-api-hindi.png', fullPage: true })
  await page.setViewportSize({ width: 390, height: 844 })
  await page.screenshot({ path: 'e2e/screenshots/plans-api-mobile.png', fullPage: true })
  await page.getByTestId('language-switch').selectOption('en')

  await page.unroute('**/api/v1/platform/saas/plans')

  const cookies = await page.context().cookies()
  const xsrf = cookies.find((cookie) => cookie.name === 'XSRF-TOKEN')
  expect(xsrf).toBeTruthy()
  const origin = new URL(page.url()).origin
  const rejected = await page.request.post('/api/v1/platform/saas/plans', {
    data: {
      code: `${code}X`,
      name: 'Planned bundle',
      version: { price_monthly: '1.00', feature_codes: ['fastag.auto_sync'] },
    },
    headers: {
      Accept: 'application/json',
      Origin: origin,
      Referer: page.url(),
      'X-Requested-With': 'XMLHttpRequest',
      'X-XSRF-TOKEN': decodeURIComponent(xsrf?.value ?? ''),
    },
  })
  expect(rejected.status()).toBe(422)
  const body = (await rejected.json()) as { error?: { code?: string } }
  expect(body.error?.code).toBe('saas_feature_not_operational')

  const stillSignedIn = await page.evaluate(async () => {
    const response = await fetch('/api/v1/auth/platform/session', {
      credentials: 'include',
      headers: { Accept: 'application/json' },
    })
    return response.status
  })
  expect(stillSignedIn).toBe(200)
  await page.reload()
  await expect(page.getByRole('heading', { name: 'Browser plan' })).toBeVisible()

  const browser = page.context().browser()
  if (!browser) throw new Error('Playwright browser is unavailable')
  const anonymous = await browser.newContext()
  const denied = await anonymous.request.get(`${origin}/api/v1/platform/companies`, {
    headers: {
      Accept: 'application/json',
      Origin: origin,
      Referer: `${origin}/`,
    },
  })
  expect(denied.status()).toBe(401)
  await anonymous.close()

  await page.goto('/plans/new')
  await page.getByLabel('Name', { exact: true }).fill('Duplicate')
  await page.getByLabel('Code', { exact: true }).fill(code)
  await page.getByTestId('save-plan').click()
  await expect(page.getByRole('alert')).toContainText('The code has already been taken.')
})

test('subscription and audit screens stay on the session', async ({ page }) => {
  await signIn(page, platform.login)
  await expect(page.getByRole('heading', { name: 'Platform overview' })).toBeVisible()
  await page.goto('/subscriptions')
  await expect(page.getByRole('heading', { level: 1, name: 'Subscriptions' })).toBeVisible()
  await expect(page.getByTestId('subscription-total-active')).toBeVisible()
  await page.reload()
  await expect(page.getByRole('heading', { level: 1, name: 'Subscriptions' })).toBeVisible()
  await page.goto('/audit')
  await expect(page.getByRole('heading', { level: 1, name: 'Audit log' })).toBeVisible()

  const cookies = await page.context().cookies()
  const xsrf = cookies.find((cookie) => cookie.name === 'XSRF-TOKEN')
  expect(xsrf).toBeTruthy()
  const origin = new URL(page.url()).origin
  const rejected = await page.request.post('/api/v1/platform/saas/subscriptions/999999/extend-trial', {
    data: { extra_days: 3 },
    headers: {
      Accept: 'application/json',
      Origin: origin,
      Referer: page.url(),
      'X-Requested-With': 'XMLHttpRequest',
      'X-XSRF-TOKEN': decodeURIComponent(xsrf?.value ?? ''),
    },
  })
  expect(rejected.status()).not.toBe(401)
  expect([404, 422]).toContain(rejected.status())
  const stillSignedIn = await page.evaluate(async () => {
    const response = await fetch('/api/v1/auth/platform/session', { credentials: 'include', headers: { Accept: 'application/json' } })
    return response.status
  })
  expect(stillSignedIn).toBe(200)
  await page.reload()
  await expect(page.getByRole('heading', { level: 1, name: 'Audit log' })).toBeVisible()
})

test('logout clears the session', async ({ page }) => {
  await signIn(page, platform.login)
  await expect(page.getByRole('heading', { name: 'Platform overview' })).toBeVisible()
  await page.getByRole('button', { name: 'Log out' }).click()
  await expect(page.getByRole('heading', { name: 'Platform sign in' })).toBeVisible()
  await page.goto('/plans')
  await expect(page.getByRole('heading', { name: 'Platform sign in' })).toBeVisible()
})

test('mfa setup and confirm uses the authenticator code', async ({ page }) => {
  await signIn(page, 'e2e-mfa@transportpro.test')
  await expect(page.getByRole('heading', { name: 'Platform overview' })).toBeVisible()
  await page.goto('/mfa')
  await page.getByRole('button', { name: 'Set up authenticator' }).click()
  const secretLine = page.getByText(/Setup secret:/)
  await expect(secretLine).toBeVisible()
  const secret = (await secretLine.innerText()).split(':').at(-1)?.trim() ?? ''
  await page.getByRole('textbox').fill(totp(secret))
  await page.getByRole('button', { name: 'Verify' }).click()
  await expect(page.getByRole('heading', { name: 'Platform overview' })).toBeVisible()
})
