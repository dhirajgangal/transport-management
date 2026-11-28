// C3.2 live checks: platform users, invitations, sessions and mandatory MFA, against the isolated
// web server only. Run through run.sh: `browser browser-c32.mjs` with C31_MAILER=log on the API.
import { createHmac } from 'node:crypto'
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import { join } from 'node:path'

const ORIGIN = 'http://127.0.0.1:4187'
const { C31_PASSWORD: password, C31_WORK: work, C31_REPO: repo } = process.env
if (!password || !work || !repo) { console.error('ISOLATION GUARD: start this through run.sh'); process.exit(97) }
const { chromium } = createRequire(join(repo, 'super-admin/package.json'))('@playwright/test')
const fixtures = JSON.parse(readFileSync(join(work, '../fixtures-c32.json'), 'utf8'))
const evidence = join(repo, 'docs/admin-audit/evidence/c3-2')
mkdirSync(evidence, { recursive: true })

const results = []
const blocked = []
const pageErrors = []
const urls = []
const check = (name, ok, detail = '') => {
  results.push({ name, ok: Boolean(ok), detail: String(detail) })
  console.log(`${ok ? 'PASS' : 'FAIL'}  ${name}${detail === '' ? '' : `  [${detail}]`}`)
}

// RFC 6238, as an authenticator app computes it.
const totp = (secret) => {
  let bits = ''
  for (const letter of secret.replace(/=+$/, '')) bits += 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'.indexOf(letter).toString(2).padStart(5, '0')
  const key = Buffer.from(bits.match(/.{8}/g).map((byte) => parseInt(byte, 2)))
  const counter = Buffer.alloc(8)
  counter.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000)))
  const digest = createHmac('sha1', key).update(counter).digest()
  const offset = digest[digest.length - 1] & 15
  return String((digest.readUInt32BE(offset) & 0x7fffffff) % 1000000).padStart(6, '0')
}

// The log mailer writes quoted-printable text into the scratch log. Returns every link token, oldest first.
const mailedTokens = () => {
  const text = readFileSync(join(work, 'storage/logs/laravel.log'), 'utf8').replace(/=\r?\n/g, '').replace(/=3D/g, '=')
  return [...text.matchAll(/accept-invitation#token=([A-Za-z0-9]{64})/g)].map((match) => match[1])
}

const browser = await chromium.launch({ channel: 'chrome', headless: true })
const open = async () => {
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, locale: 'en-IN', timezoneId: 'Asia/Kolkata' })
  await context.route('**/*', (route) => {
    const url = new URL(route.request().url())
    urls.push(url.href)
    if (url.origin === ORIGIN) return route.continue()
    blocked.push(url.href)
    return route.abort('blockedbyclient')
  })
  const page = await context.newPage()
  page.setDefaultTimeout(15000)
  page.on('pageerror', (error) => pageErrors.push(error.message))
  return page
}
const settle = async (page) => {
  await page.waitForLoadState('networkidle')
  await page.locator('h1').first().waitFor()
  await page.evaluate(() => document.fonts.ready)
}
const go = async (page, path) => { await page.goto(ORIGIN + path); await settle(page) }
const api = (page, method, path, body) => page.evaluate(async ({ method, path, body }) => {
  const row = document.cookie.split('; ').find((part) => part.startsWith('XSRF-TOKEN='))
  const response = await fetch(path, {
    method, credentials: 'include', body: body ? JSON.stringify(body) : undefined,
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': row ? decodeURIComponent(row.slice(11)) : '' },
  })
  return { status: response.status, body: await response.json().catch(() => null) }
}, { method, path, body })
const signIn = async (page, email, secret = password) => {
  await go(page, '/login')
  await page.locator('input[autocomplete="username"]').fill(email)
  await page.locator('input[autocomplete="current-password"]').fill(secret)
  await page.locator('button[type="submit"]').click()
}
const verifyMfa = async (page, secret) => {
  await page.waitForURL(`${ORIGIN}/mfa`)
  await settle(page)
  await page.locator('input[autocomplete="one-time-code"]').fill(totp(secret))
  await page.locator('button[type="submit"]').click()
  await page.waitForURL(`${ORIGIN}/`)
  await settle(page)
}
const theme = async (page, value) => {
  const control = page.getByTestId('theme-switch')
  if (await control.inputValue() === value) return
  const saved = page.waitForResponse((response) => response.request().method() === 'PATCH')
  await control.selectOption(value)
  await saved
}
// On wide screens the shell scrolls inside the parent of <main>; auth pages have no <main>.
const shot = async (page, name, locale, mode, width = 1440) => {
  const size = page.viewportSize()
  const box = await page.evaluate(() => {
    const main = document.querySelector('main')
    const scroller = main?.parentElement
    scroller?.scrollTo(0, 0)
    window.scrollTo(0, 0)
    const scrolls = scroller && getComputedStyle(scroller).overflowY === 'auto'
    return { main: main ? main.scrollWidth - main.clientWidth : 0, page: document.documentElement.scrollWidth - window.innerWidth, hidden: scrolls ? scroller.scrollHeight - scroller.clientHeight : 0 }
  })
  check(`no horizontal overflow: ${name} ${locale} ${mode} ${width}`, box.main <= 0 && box.page <= 0, `main ${box.main}, page ${box.page}`)
  if (box.hidden > 0) {
    await page.setViewportSize({ width: size.width, height: size.height + box.hidden })
    await page.evaluate(() => new Promise((done) => requestAnimationFrame(() => requestAnimationFrame(done))))
    await page.waitForTimeout(250)
  }
  await page.screenshot({ path: join(evidence, `${name}-${locale}-${mode}-${width}.png`), fullPage: true, animations: 'disabled' })
  if (box.hidden > 0) await page.setViewportSize(size)
}
const menu = async (page, row, item) => {
  await row.getByRole('button', { name: /Actions for/ }).click()
  await page.getByRole('menuitem', { name: item, exact: true }).click()
}
const confirm = async (page) => {
  const dialog = page.getByRole('dialog')
  const answered = page.waitForResponse((response) => response.request().method() === 'POST' && response.url().includes('/api/v1/platform/'))
  await dialog.getByRole('button', { name: 'Confirm' }).click()
  const response = await answered
  await dialog.waitFor({ state: 'hidden' }).catch(() => {})
  return response
}

const inviteeEmail = 'c32-invitee@transportpro.test'
const inviteePassword = `${password}-invitee`
try {
  const admin = await open()
  await signIn(admin, fixtures.admin.email)
  await admin.waitForURL(`${ORIGIN}/mfa`)
  await settle(admin)
  await admin.getByText('Enter the 6-digit code', { exact: false }).waitFor()
  check('enrolled admin is asked to verify, not to set up', await admin.getByRole('button', { name: /set up/i }).count() === 0)
  let answer = await api(admin, 'GET', '/api/v1/platform/users')
  check('password alone gives no platform access', answer.status === 403 && answer.body?.error?.code === 'mfa_required', `${answer.status} ${answer.body?.error?.code}`)
  await shot(admin, 'mfa-verify', 'en', 'light')
  await verifyMfa(admin, fixtures.admin.secret)
  check('C31-01: header shows Super Admin', (await admin.getByTestId('header-role').innerText()) === 'Super Admin')

  // A second browser with only the password stays locked although the account verified elsewhere.
  const stranger = await open()
  await signIn(stranger, fixtures.admin.email)
  await stranger.waitForURL(`${ORIGIN}/mfa`)
  await settle(stranger)
  answer = await api(stranger, 'GET', '/api/v1/platform/users')
  check('MFA belongs to the session', answer.status === 403 && answer.body?.error?.code === 'mfa_required', `${answer.status} ${answer.body?.error?.code}`)
  answer = await api(stranger, 'POST', '/api/v1/auth/platform/mfa/setup')
  check('password alone cannot replace the authenticator', answer.status === 409 && answer.body?.error?.code === 'mfa_verification_required', `${answer.status} ${answer.body?.error?.code}`)
  await stranger.context().close()
  // That sign-in must not lock the verified session out.
  check('verified session keeps working', (await api(admin, 'GET', '/api/v1/platform/users')).status === 200)

  await go(admin, '/users/invite')
  await admin.getByTestId('delivery-notice').waitFor()
  check('invite screen says mail is a test delivery', (await admin.getByTestId('delivery-notice').innerText()).startsWith('Test mail delivery'))
  check('invite screen offers no password field', await admin.locator('input[type="password"]').count() === 0)
  check('expiry shown as 72 hours', await admin.locator('input[value="72 hours"]').count() === 1)
  for (const mode of ['light', 'dark']) { await theme(admin, mode); await shot(admin, 'invite', 'en', mode) }
  await theme(admin, 'light')
  await admin.locator('input[name="name"]').fill('C32 Invitee')
  await admin.locator('input[name="email"]').fill(inviteeEmail)
  await admin.getByRole('button', { name: 'Send invitation' }).click()
  await admin.waitForURL(`${ORIGIN}/users`)
  await settle(admin)
  check('invitation confirmed on the users screen', await admin.getByText(`Invitation created for ${inviteeEmail}.`).waitFor().then(() => true, () => false))
  const token = mailedTokens().at(-1)
  check('invitation link written by the test mailer', token?.length === 64)
  const listing = await api(admin, 'GET', '/api/v1/platform/invitations')
  check('listing never returns the token or its hash', !JSON.stringify(listing.body).includes(token) && !/token/i.test(JSON.stringify(listing.body.data.invitations)))
  await admin.getByTestId('invitation-1').waitFor()
  check('pending invitation listed', (await admin.getByTestId('invitation-1').innerText()).includes('Pending'))
  for (const mode of ['light', 'dark']) { await theme(admin, mode); await shot(admin, 'users', 'en', mode) }
  await theme(admin, 'light')

  const invitee = await open()
  await go(invitee, `/accept-invitation#token=${token}`)
  await invitee.getByRole('button', { name: 'Create account' }).waitFor()
  check('token removed from the address bar', !invitee.url().includes(token), new URL(invitee.url()).hash || 'no hash')
  await shot(invitee, 'accept-invitation', 'en', 'light')
  await invitee.locator('input[autocomplete="new-password"]').nth(0).fill(inviteePassword)
  await invitee.locator('input[autocomplete="new-password"]').nth(1).fill(inviteePassword)
  await invitee.getByRole('button', { name: 'Create account' }).click()
  await invitee.getByText('Your account is ready.', { exact: false }).waitFor()
  await invitee.goto('about:blank')
  await go(invitee, `/accept-invitation#token=${token}`)
  await invitee.getByRole('alert').waitFor()
  check('a used link is refused', (await invitee.getByRole('alert').innerText()).includes('already used'), await invitee.getByRole('alert').innerText())

  await signIn(invitee, inviteeEmail, inviteePassword)
  await invitee.waitForURL(`${ORIGIN}/mfa`)
  await settle(invitee)
  check('new account must set up MFA', await invitee.getByText('Multi-factor authentication is required', { exact: false }).waitFor().then(() => true, () => false))
  await invitee.getByRole('button', { name: /set up/i }).waitFor()
  answer = await api(invitee, 'GET', '/api/v1/platform/companies')
  check('no platform access before MFA setup', answer.status === 403 && answer.body?.error?.code === 'mfa_setup_required', `${answer.status} ${answer.body?.error?.code}`)
  check('code entry waits for setup', await invitee.locator('button[type="submit"]').isDisabled())
  await shot(invitee, 'mfa-setup', 'en', 'light')
  await invitee.getByRole('button', { name: /set up/i }).click()
  const secretLine = invitee.locator('p', { hasText: /[A-Z2-7]{32}/ })
  await secretLine.waitFor()
  const inviteeSecret = (await secretLine.innerText()).match(/[A-Z2-7]{32}/)[0]
  await invitee.locator('input[autocomplete="one-time-code"]').fill(totp(inviteeSecret))
  await invitee.locator('button[type="submit"]').click()
  await invitee.waitForURL(`${ORIGIN}/`)
  await settle(invitee)
  check('C31-01: header shows Support', (await invitee.getByTestId('header-role').innerText()) === 'Support')
  await go(invitee, '/users')
  check('support sees the restricted notice', await invitee.getByTestId('super-admin-only').isVisible())
  for (const path of ['users', 'sessions', 'invitations']) {
    answer = await api(invitee, 'GET', `/api/v1/platform/${path}`)
    check(`support refused: GET ${path}`, answer.status === 403 && answer.body?.error?.code === 'platform_role_forbidden', `${answer.status} ${answer.body?.error?.code}`)
  }
  await shot(invitee, 'users-support', 'en', 'light')

  await go(admin, '/users/sessions')
  const inviteeRow = () => admin.locator('tr', { hasText: 'C32 Invitee' })
  await inviteeRow().first().waitFor()
  check('sessions list marks the current session', await admin.locator('tr', { hasText: 'Current' }).count() === 1)
  check('sessions list shows the device', (await inviteeRow().first().innerText()).includes('Chrome'))
  for (const mode of ['light', 'dark']) { await theme(admin, mode); await shot(admin, 'sessions', 'en', mode) }
  await theme(admin, 'light')
  await menu(admin, inviteeRow().first(), 'Revoke this session')
  check('revoke accepted', (await confirm(admin)).status() === 200)
  answer = await api(invitee, 'GET', '/api/v1/auth/platform/session')
  check('revoked session loses access at once', answer.status === 401, answer.status)
  await go(invitee, '/')
  await invitee.waitForURL(`${ORIGIN}/login`)
  check('revoked browser returns to sign in', true)

  await signIn(invitee, inviteeEmail, inviteePassword)
  await verifyMfa(invitee, inviteeSecret)
  await go(admin, '/users')
  const userRow = (name) => admin.locator('tr[data-testid^="user-"]', { hasText: name })
  await userRow('C32 Super Admin').getByRole('button', { name: /Actions for/ }).click()
  check('own deactivation disabled', await admin.getByRole('menuitem', { name: 'Deactivate' }).getAttribute('aria-disabled') === 'true')
  await admin.keyboard.press('Escape')
  answer = await api(admin, 'POST', `/api/v1/platform/users/${fixtures.admin.id}/deactivate`)
  check('own deactivation refused by the server', answer.status === 409 && answer.body?.error?.code === 'cannot_deactivate_self', answer.body?.error?.code)
  await menu(admin, userRow('C32 Invitee'), 'Deactivate')
  await shot(admin, 'users-deactivate-confirm', 'en', 'light')
  check('deactivation accepted', (await confirm(admin)).status() === 200)
  await userRow('C32 Invitee').getByText('Deactivated').waitFor()
  answer = await api(invitee, 'GET', '/api/v1/auth/platform/session')
  check('deactivated user loses access at once', answer.status === 401 || answer.status === 403, answer.status)
  await signIn(invitee, inviteeEmail, inviteePassword)
  await invitee.getByText('This platform account is inactive.').waitFor()
  check('deactivated user cannot sign in', invitee.url().endsWith('/login'))
  await menu(admin, userRow('C32 Invitee'), 'Activate')
  check('activation accepted', (await confirm(admin)).status() === 200)
  await signIn(invitee, inviteeEmail, inviteePassword)
  await verifyMfa(invitee, inviteeSecret)
  check('activated user signs in with the same authenticator', true)

  await go(admin, '/users/invite')
  await admin.locator('input[name="name"]').fill('C32 Resend')
  await admin.locator('input[name="email"]').fill('c32-resend@transportpro.test')
  await admin.getByRole('button', { name: 'Send invitation' }).click()
  await admin.waitForURL(`${ORIGIN}/users`)
  await settle(admin)
  const first = mailedTokens().at(-1)
  const row = () => admin.locator('tr[data-testid^="invitation-"]', { hasText: 'c32-resend' })
  await menu(admin, row(), 'Resend')
  check('resend accepted', (await confirm(admin)).status() === 200)
  const second = mailedTokens().at(-1)
  answer = await api(admin, 'POST', '/api/v1/auth/platform/invitations/inspect', { token: first })
  check('resend invalidates the earlier link', first !== second && answer.status === 404 && answer.body?.error?.code === 'invitation_invalid', answer.body?.error?.code)
  await menu(admin, row(), 'Withdraw')
  check('withdraw accepted', (await confirm(admin)).status() === 200)
  await row().getByText('Withdrawn').waitFor()
  answer = await api(admin, 'POST', '/api/v1/auth/platform/invitations/inspect', { token: second })
  check('a withdrawn link is refused', answer.status === 410 && answer.body?.error?.code === 'invitation_revoked', answer.body?.error?.code)

  const legacy = await open()
  await signIn(legacy, fixtures.legacy.email)
  await legacy.waitForURL(`${ORIGIN}/mfa`)
  await settle(legacy)
  answer = await api(legacy, 'GET', '/api/v1/platform/companies')
  check('existing account without MFA is made to set it up', answer.status === 403 && answer.body?.error?.code === 'mfa_setup_required', answer.body?.error?.code)
  await legacy.getByRole('button', { name: 'Back to sign in' }).click()
  await legacy.waitForURL(`${ORIGIN}/login`)
  await legacy.locator('input[autocomplete="username"]').waitFor()
  check('MFA screen offers a way back that ends the sign-in', (await api(legacy, 'GET', '/api/v1/auth/platform/session')).status === 401)

  await go(admin, '/users')
  for (const locale of ['hi', 'gu']) {
    const saved = admin.waitForResponse((response) => response.request().method() === 'PATCH')
    await admin.getByTestId('language-switch').selectOption(locale)
    await saved
    await settle(admin)
    check(`users screen translated (${locale})`, (await admin.locator('h1').first().innerText()) !== 'Platform users', await admin.locator('h1').first().innerText())
    await shot(admin, 'users', locale, 'light')
  }
  const back = admin.waitForResponse((response) => response.request().method() === 'PATCH')
  await admin.getByTestId('language-switch').selectOption('en')
  await back
  await admin.setViewportSize({ width: 390, height: 844 })
  for (const [name, path] of [['users', '/users'], ['invite', '/users/invite'], ['sessions', '/users/sessions']]) {
    await go(admin, path)
    await shot(admin, name, 'en', 'light', 390)
  }
  await admin.setViewportSize({ width: 1440, height: 900 })

  await go(admin, '/users/sessions')
  await menu(admin, admin.locator('tr', { hasText: 'Current' }), 'Revoke this session')
  check('own-session warning shown', (await admin.getByRole('dialog').innerText()).includes('You will be signed out'))
  await confirm(admin)
  await admin.waitForURL(`${ORIGIN}/login`)
  check('revoking your own session signs you out', (await api(admin, 'GET', '/api/v1/auth/platform/session')).status === 401)

  check('no request URL carried an invitation token', !urls.some((url) => mailedTokens().some((value) => url.includes(value))))
  const unexpected = blocked.filter((url) => !url.startsWith('https://fonts.googleapis.com/'))
  check('only the known Google Fonts link was attempted off-origin, and blocked', unexpected.length === 0, unexpected.join(', ') || `${blocked.length} font requests blocked`)
  check('no page errors', pageErrors.length === 0, pageErrors.join(' | '))
} catch (error) {
  check('script completed', false, error.message)
  const pages = browser.contexts().flatMap((context) => context.pages())
  for (const [index, page] of pages.entries()) await page.screenshot({ path: join(work, `failure-c32-${index}.png`), fullPage: true }).catch(() => {})
} finally {
  await browser.close()
  writeFileSync(join(evidence, 'results.json'), `${JSON.stringify({ ran_at: new Date().toISOString(), origin: ORIGIN, passed: results.filter((r) => r.ok).length, failed: results.filter((r) => !r.ok).length, results }, null, 2)}\n`)
  console.log(`\n${results.filter((r) => r.ok).length} passed, ${results.filter((r) => !r.ok).length} failed`)
  process.exitCode = results.every((r) => r.ok) ? 0 : 1
}
