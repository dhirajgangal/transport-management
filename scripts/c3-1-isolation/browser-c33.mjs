// C3.3 live checks: roles, MFA recovery codes, MFA reset and the platform password rule, against the
// isolated web server only. Same setup as C3.2 (seed-c32 data, C31_MAILER=log on the API).
import { createHmac } from 'node:crypto'
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import { join } from 'node:path'

const ORIGIN = 'http://127.0.0.1:4187'
const { C31_PASSWORD: password, C31_WORK: work, C31_REPO: repo } = process.env
if (!password || !work || !repo) { console.error('ISOLATION GUARD: start this through run.sh'); process.exit(97) }
const { chromium } = createRequire(join(repo, 'super-admin/package.json'))('@playwright/test')
const fixtures = JSON.parse(readFileSync(join(work, '../fixtures-c32.json'), 'utf8'))
const evidence = join(repo, 'docs/admin-audit/evidence/c3-3')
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

const inviteeEmail = 'c33-invitee@transportpro.test'
const first = `${password}-first`
const changed = `${password}-changed`
const codesOn = async (page) => {
  await page.getByTestId('recovery-codes').waitFor()
  return page.getByTestId('recovery-codes').locator('li').allInnerTexts()
}
const toMfa = async (page, email, secret) => {
  await signIn(page, email, secret)
  await page.waitForURL(`${ORIGIN}/mfa`)
  await settle(page)
}
const useRecovery = async (page, code) => {
  await page.getByRole('button', { name: /^(Use a recovery code|Use the authenticator)$/ }).waitFor()
  const toggle = page.getByRole('button', { name: 'Use a recovery code' })
  if (await toggle.count()) await toggle.click()
  await page.locator('input[autocomplete="one-time-code"]').fill(code)
  const answered = page.waitForResponse((response) => response.url().endsWith('/mfa/recovery'))
  await page.locator('button[type="submit"]').click()
  return (await answered).status()
}
const stepUp = async (page, secretWord, code, expected) => {
  const dialog = page.getByRole('dialog')
  await dialog.locator('input[autocomplete="current-password"]').fill(secretWord)
  await dialog.locator('input[autocomplete="one-time-code"]').fill(code)
  const answered = page.waitForResponse((response) => response.request().method() === 'POST')
  await dialog.locator('button[type="submit"]').click()
  const status = (await answered).status()
  if (expected === 200) await dialog.waitFor({ state: 'hidden' })
  return status
}
const row = (page, name) => page.locator('tr[data-testid^="user-"]', { hasText: name })
const status = async (page, path) => (await api(page, 'GET', path)).status

try {
  const admin = await open()
  await toMfa(admin, fixtures.admin.email)
  await verifyMfa(admin, fixtures.admin.secret)

  await go(admin, '/users/roles')
  await admin.getByTestId('capability-platform_access').waitFor()
  check('roles table shows support denied platform access', (await admin.getByTestId('capability-platform_access').innerText()).includes('Denied'))
  check('roles table has exactly the two fixed roles', await admin.locator('thead th').count() === 3)
  for (const mode of ['light', 'dark']) { await theme(admin, mode); await shot(admin, 'roles', 'en', mode) }
  await theme(admin, 'light')

  const second = await open()
  await toMfa(second, fixtures.second.email)
  await verifyMfa(second, fixtures.second.secret)
  await go(admin, '/users')
  await row(admin, 'C32 Super Admin').getByRole('button', { name: /Actions for/ }).click()
  check('own role and own MFA reset disabled', await admin.getByRole('menuitem', { name: 'Make support' }).getAttribute('aria-disabled') === 'true' && await admin.getByRole('menuitem', { name: 'Reset MFA' }).getAttribute('aria-disabled') === 'true')
  await admin.keyboard.press('Escape')
  let answer = await api(admin, 'PATCH', `/api/v1/platform/users/${fixtures.admin.id}/role`, { platform_role: 'support' })
  check('own role change refused by the server', answer.status === 409 && answer.body?.error?.code === 'cannot_change_own_role', answer.body?.error?.code)
  const confirmRole = async (item) => {
    await menu(admin, row(admin, 'C32 Second Admin'), item)
    const answered = admin.waitForResponse((response) => response.request().method() === 'PATCH' && response.url().includes('/role'))
    await admin.getByRole('dialog').getByRole('button', { name: 'Confirm' }).click()
    return (await answered).status()
  }
  check('role change accepted', await confirmRole('Make support') === 200)
  await row(admin, 'C32 Second Admin').getByText('Support', { exact: true }).waitFor()
  answer = await api(second, 'GET', '/api/v1/platform/users')
  check('demotion applies on the next request', answer.status === 403 && answer.body?.error?.code === 'platform_role_forbidden', answer.status)
  check('demoted operator keeps read-only access', await status(second, '/api/v1/platform/companies') === 200 && (await api(second, 'POST', '/api/v1/platform/saas/features', {})).status === 403)
  check('promotion accepted', await confirmRole('Make super admin') === 200)
  check('promoted operator regains management', await status(second, '/api/v1/platform/users') === 200)
  await second.context().close()

  await go(admin, '/users/invite')
  await admin.locator('input[name="name"]').fill('C33 Invitee')
  await admin.locator('input[name="email"]').fill(inviteeEmail)
  await admin.getByRole('button', { name: 'Send invitation' }).click()
  await admin.waitForURL(`${ORIGIN}/users`)
  const token = mailedTokens().at(-1)

  const invitee = await open()
  await go(invitee, `/accept-invitation#token=${token}`)
  const create = invitee.getByRole('button', { name: 'Create account' })
  await create.waitFor()
  const fill = async (value) => { for (const index of [0, 1]) await invitee.locator('input[autocomplete="new-password"]').nth(index).fill(value) }
  await fill('Eleven-char')
  check('11-character password blocked in the form', await create.isDisabled())
  answer = await api(invitee, 'POST', '/api/v1/auth/platform/invitations/accept', { token, password: 'Eleven-char', password_confirmation: 'Eleven-char' })
  check('11-character password refused by the server', answer.status === 422, answer.status)
  await fill(first)
  await create.click()
  await invitee.getByText('Your account is ready.', { exact: false }).waitFor()

  await toMfa(invitee, inviteeEmail, first)
  await invitee.getByRole('button', { name: /set up/i }).click()
  const secretLine = invitee.locator('p', { hasText: /[A-Z2-7]{32}/ })
  await secretLine.waitFor()
  const secret = (await secretLine.innerText()).match(/[A-Z2-7]{32}/)[0]
  await invitee.locator('input[autocomplete="one-time-code"]').fill(totp(secret))
  await invitee.locator('button[type="submit"]').click()
  const codes = await codesOn(invitee)
  check('ten distinct recovery codes shown after setup', new Set(codes).size === 10, codes.length)
  await shot(invitee, 'recovery-codes', 'en', 'light')
  await invitee.getByRole('button', { name: 'I have saved these codes' }).click()
  await invitee.waitForURL(`${ORIGIN}/`)
  await go(invitee, '/profile')
  await invitee.getByText('10 of 10 recovery codes unused').waitFor()
  check('codes cannot be seen again', !(await invitee.locator('body').innerText()).includes(codes[0]) && !JSON.stringify((await api(invitee, 'GET', '/api/v1/auth/platform/mfa/recovery-codes')).body).includes(codes[0]))
  const stored = await invitee.evaluate(() => JSON.stringify([localStorage, sessionStorage]))
  check('codes not kept in browser storage', !stored.includes(codes[0]))

  const other = await open()
  await toMfa(other, inviteeEmail, first)
  await other.getByRole('button', { name: 'Use a recovery code' }).click()
  await shot(other, 'mfa-recovery', 'en', 'light')
  check('recovery code signs in', await useRecovery(other, codes[0]) === 200)
  await other.waitForURL(`${ORIGIN}/`)
  const third = await open()
  await toMfa(third, inviteeEmail, first)
  check('used recovery code refused', await useRecovery(third, codes[0]) === 422)
  await third.getByText('That recovery code is not valid or was already used.').waitFor()
  check('password alone still has no platform access', await status(third, '/api/v1/platform/companies') === 403)

  await go(invitee, '/profile')
  await invitee.getByText('9 of 10 recovery codes unused').waitFor()
  for (const mode of ['light', 'dark']) { await theme(invitee, mode); await shot(invitee, 'profile-security', 'en', mode) }
  await theme(invitee, 'light')
  await invitee.getByRole('button', { name: 'New recovery codes' }).click()
  check('regeneration refuses a wrong password', await stepUp(invitee, 'not-the-password', totp(secret), 422) === 422)
  await invitee.getByText('The password or code is not correct.').waitFor()
  await shot(invitee, 'step-up-error', 'en', 'light')
  check('regeneration accepted with password and code', await stepUp(invitee, first, totp(secret), 200) === 200)
  const regenerated = await codesOn(invitee)
  check('new codes replace the old', regenerated.length === 10 && !regenerated.some((code) => codes.includes(code)))
  await invitee.getByRole('button', { name: 'I have saved these codes' }).click()
  check('old unused code refused after regeneration', await useRecovery(third, codes[1]) === 422)

  await invitee.getByRole('button', { name: 'Replace authenticator' }).click()
  check('replacement accepts password and a recovery code', await stepUp(invitee, first, regenerated[0], 200) === 200)
  await secretLine.waitFor()
  const replacement = (await secretLine.innerText()).match(/[A-Z2-7]{32}/)[0]
  await invitee.locator('input[autocomplete="one-time-code"]').fill(totp(replacement))
  await invitee.getByRole('button', { name: 'Activate new authenticator' }).click()
  const afterReplace = await codesOn(invitee)
  check('replacement issues new codes', replacement !== secret && !afterReplace.some((code) => regenerated.includes(code)))
  await invitee.getByRole('button', { name: 'I have saved these codes' }).click()
  check('other sessions lose MFA after replacement', await status(other, '/api/v1/platform/companies') === 403)
  answer = await api(third, 'POST', '/api/v1/auth/platform/mfa/verify', { code: totp(secret) })
  check('old authenticator no longer verifies', answer.status === 422, answer.status)

  await invitee.getByRole('button', { name: 'Change password' }).click()
  await invitee.locator('input[autocomplete="current-password"]').fill(first)
  await invitee.locator('input[autocomplete="new-password"]').nth(0).fill(changed)
  await invitee.locator('input[autocomplete="new-password"]').nth(1).fill(changed)
  await invitee.locator('form button[type="submit"]').click()
  await invitee.getByText('Password changed.', { exact: false }).waitFor()
  check('password change ends other sessions', await status(other, '/api/v1/auth/platform/session') === 401)
  check('the changing session stays signed in', await status(invitee, '/api/v1/platform/companies') === 200)

  await go(admin, '/users')
  await menu(admin, row(admin, 'C33 Invitee'), 'Reset MFA')
  check('MFA reset refuses a wrong password', await stepUp(admin, 'not-the-password', totp(fixtures.admin.secret), 422) === 422)
  check('target unaffected after the refusal', await status(invitee, '/api/v1/platform/companies') === 200)
  await shot(admin, 'reset-mfa-dialog', 'en', 'light')
  check('MFA reset accepted', await stepUp(admin, password, totp(fixtures.admin.secret), 200) === 200)
  await row(admin, 'C33 Invitee').getByText('Not set up').waitFor()
  check('reset ends the target sessions', await status(invitee, '/api/v1/auth/platform/session') === 401)
  const after = await open()
  await toMfa(after, inviteeEmail, changed)
  await after.getByRole('button', { name: /set up/i }).waitFor()
  answer = await api(after, 'GET', '/api/v1/platform/companies')
  check('reset account must set up MFA again', answer.status === 403 && answer.body?.error?.code === 'mfa_setup_required', answer.body?.error?.code)
  answer = await api(after, 'POST', '/api/v1/auth/platform/mfa/recovery', { recovery_code: afterReplace[0] })
  check('recovery codes die with the reset', answer.status === 422 && answer.body?.error?.code === 'mfa_not_enabled', answer.body?.error?.code)
  const audit = await api(admin, 'GET', '/api/v1/platform/audit-events?per_page=100')
  const actions = JSON.stringify(audit.body)
  for (const action of ['platform.user.role_changed', 'platform.user.mfa_reset', 'auth.platform.reauthentication_failed', 'auth.platform.mfa_recovery_used', 'auth.platform.mfa_recovery_failed', 'auth.platform.mfa_recovery_codes_generated', 'auth.password.changed']) check(`audited: ${action}`, actions.includes(action))
  check('audit log holds no recovery code', ![...codes, ...regenerated, ...afterReplace].some((code) => actions.includes(code)))

  for (const locale of ['hi', 'gu']) {
    await go(admin, '/users/roles')
    const saved = admin.waitForResponse((response) => response.request().method() === 'PATCH')
    await admin.getByTestId('language-switch').selectOption(locale)
    await saved
    await settle(admin)
    check(`roles screen translated (${locale})`, (await admin.locator('h1').first().innerText()) !== 'Roles & permissions', await admin.locator('h1').first().innerText())
    await shot(admin, 'roles', locale, 'light')
    await go(admin, '/profile')
    await shot(admin, 'profile-security', locale, 'light')
  }
  const back = admin.waitForResponse((response) => response.request().method() === 'PATCH')
  await admin.getByTestId('language-switch').selectOption('en')
  await back
  await admin.setViewportSize({ width: 390, height: 844 })
  for (const [name, path] of [['roles', '/users/roles'], ['profile-security', '/profile'], ['users', '/users']]) {
    await go(admin, path)
    await shot(admin, name, 'en', 'light', 390)
  }

  check('no request URL carried a recovery code', !urls.some((url) => [...codes, ...regenerated].some((code) => url.includes(code))))
  const unexpected = blocked.filter((url) => !url.startsWith('https://fonts.googleapis.com/'))
  check('only the known Google Fonts link was attempted off-origin, and blocked', unexpected.length === 0, unexpected.join(', ') || `${blocked.length} font requests blocked`)
  check('no page errors', pageErrors.length === 0, pageErrors.join(' | '))
} catch (error) {
  check('script completed', false, error.message)
  const pages = browser.contexts().flatMap((context) => context.pages())
  for (const [index, page] of pages.entries()) await page.screenshot({ path: join(work, `failure-c33-${index}.png`), fullPage: true }).catch(() => {})
} finally {
  await browser.close()
  writeFileSync(join(evidence, 'results.json'), `${JSON.stringify({ ran_at: new Date().toISOString(), origin: ORIGIN, passed: results.filter((r) => r.ok).length, failed: results.filter((r) => !r.ok).length, results }, null, 2)}\n`)
  console.log(`\n${results.filter((r) => r.ok).length} passed, ${results.filter((r) => !r.ok).length} failed`)
  process.exitCode = results.every((r) => r.ok) ? 0 : 1
}
