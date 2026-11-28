// MFA setup fix: reproduces the failure on an out-of-date schema, then runs the complete sign-in flow
// against the isolated web server only. Phases: `reproduce` (before the last migration), then `flow`.
import { createHmac } from 'node:crypto'
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import { join } from 'node:path'

const ORIGIN = 'http://127.0.0.1:4187'
const { C31_PASSWORD: password, C31_WORK: work, C31_REPO: repo } = process.env
if (!password || !work || !repo) { console.error('ISOLATION GUARD: start this through run.sh'); process.exit(97) }
const { chromium } = createRequire(join(repo, 'super-admin/package.json'))('@playwright/test')
const fixtures = JSON.parse(readFileSync(join(work, '../fixtures-c32.json'), 'utf8'))
const evidence = join(repo, 'docs/admin-audit/evidence/mfa-fix')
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

const phase = process.argv[2]
const user = fixtures.fresh
const mask = (page) => [page.getByTestId('authenticator-qr'), page.getByTestId('manual-key'), page.getByTestId('recovery-codes').locator('ul')]
const capture = async (page, name, width = 1440) => {
  const over = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)
  check(`no horizontal overflow: ${name} ${width}`, over <= 0, over)
  await page.screenshot({ path: join(evidence, `${name}-${width}.png`), fullPage: true, mask: mask(page), animations: 'disabled' })
}
const button = (page, name) => page.getByRole('button', { name, exact: true })
const field = (page) => page.locator('input[autocomplete="one-time-code"]')
const toMfa = async (page, email) => {
  await signIn(page, email)
  await page.waitForURL(`${ORIGIN}/mfa`)
  await page.getByRole('heading', { name: 'Two-step verification' }).waitFor()
  await page.locator('p', { hasText: /authenticator/i }).first().waitFor()
}
const answerOf = async (page, path, action) => {
  const waiting = page.waitForResponse((response) => response.url().endsWith(path) && response.request().method() === 'POST')
  await action()
  const response = await waiting
  return { status: response.status(), method: response.request().method(), path: new URL(response.url()).pathname, body: await response.json().catch(() => null) }
}
const setUp = async (page, label = 'Set up authenticator') => {
  const answer = await answerOf(page, '/mfa/setup', () => button(page, label).click())
  await page.getByTestId('authenticator-qr').waitFor()
  return answer.body.data
}
const submit = async (page, code, path) => {
  await field(page).fill(code)
  return answerOf(page, path, () => button(page, 'Verify').click())
}
const wrong = (secret) => (totp(secret) === '000000' ? '111111' : '000000')
const dashboard = async (page) => { await page.waitForURL(`${ORIGIN}/`); await settle(page) }
// The sign-in form returns only once the server has confirmed the sign-out.
const signOut = async (page) => { await button(page, 'Log out').click(); await page.waitForURL(`${ORIGIN}/login`); await page.locator('input[autocomplete="username"]').waitFor() }

try {
  const page = await open()
  await page.context().grantPermissions(['clipboard-read', 'clipboard-write'], { origin: ORIGIN })

  if (phase === 'reproduce') {
    await toMfa(page, user.email)
    const session = await api(page, 'GET', '/api/v1/auth/platform/session')
    check('session: signed in, MFA not set up, not satisfied', session.status === 200 && session.body.data.mfa_setup_required === true && session.body.data.mfa_satisfied === false)
    const answer = await answerOf(page, '/mfa/setup', () => button(page, 'Set up authenticator').click())
    check('reproduced: POST /api/v1/auth/platform/mfa/setup fails on the missing column', answer.status === 503 && answer.body.error.code === 'database_not_migrated', `${answer.method} ${answer.path} ${answer.status} ${answer.body?.error?.code}`)
    check('response carries no SQL', !/SQLSTATE|mfa_pending_secret|update `/i.test(JSON.stringify(answer.body)))
    await page.getByText('The server database is missing a required update.', { exact: false }).waitFor()
    check('screen names the cause and status instead of "Request failed"', (await page.getByRole('alert').innerText()).includes('(HTTP 503)') && !(await page.locator('body').innerText()).includes('Request failed'))
    check('no QR code or key shown', await page.getByTestId('authenticator-qr').count() === 0)
    await capture(page, 'setup-error-pending-migration')
  } else {
    await go(page, '/mfa')
    await page.waitForURL(`${ORIGIN}/login`)
    check('signed out: /mfa goes to sign in', true)

    await toMfa(page, user.email)
    await button(page, 'Set up authenticator').waitFor()
    check('first setup asks for no code before a key exists', await field(page).count() === 0)
    const first = await setUp(page)
    check('QR code and manual key shown', await page.getByTestId('manual-key').innerText().then((text) => text.replace(/\s/g, '') === first.secret))
    await page.getByTestId('authenticator-qr').screenshot({ path: join(work, '../mfa-qr.png') })
    writeFileSync(join(work, '../mfa-qr.txt'), first.otpauth_url)
    await button(page, 'Copy key').click()
    await page.getByText('Key copied').waitFor()
    check('copy button copies the exact key', await page.evaluate(() => navigator.clipboard.readText()) === first.secret)
    await capture(page, 'setup')
    await field(page).fill('12a 34')
    check('only digits accepted, fewer than six cannot submit', await field(page).inputValue() === '1234' && await button(page, 'Verify').isDisabled())
    await field(page).fill('1234567')
    check('never more than six digits', (await field(page).inputValue()).length === 6)
    let answer = await submit(page, wrong(first.secret), '/mfa/confirm')
    await page.getByText('Invalid MFA code.').waitFor()
    check('wrong code: 422 and a clear message', answer.status === 422, answer.status)
    check('no access before verification', (await api(page, 'GET', '/api/v1/platform/companies')).body?.error?.code === 'mfa_setup_required')
    const second = await setUp(page, 'Start again with a new key')
    check('a new key replaces the earlier one', second.secret !== first.secret)
    answer = await submit(page, totp(first.secret), '/mfa/confirm')
    check('a code from the earlier key is refused', answer.status === 422, answer.status)
    answer = await submit(page, totp(second.secret), '/mfa/confirm')
    await page.getByTestId('recovery-codes').waitFor()
    const recovery = await page.getByTestId('recovery-codes').locator('li').allInnerTexts()
    check('setup completes with ten recovery codes', answer.status === 200 && recovery.length === 10)
    check('key and QR removed after confirmation', await page.getByTestId('authenticator-qr').count() === 0)
    await capture(page, 'recovery-codes')
    await button(page, 'I have saved these codes').click()
    await dashboard(page)
    check('dashboard reached with MFA passed', (await api(page, 'GET', '/api/v1/platform/companies')).status === 200)
    await go(page, '/mfa').catch(() => {})
    await page.waitForURL(`${ORIGIN}/`)
    check('already verified: /mfa returns to the dashboard', true)
    await settle(page)

    await signOut(page)
    await toMfa(page, user.email)
    await field(page).waitFor()
    check('existing MFA login: code only, no setup button or QR', await button(page, 'Set up authenticator').count() === 0 && await page.getByTestId('authenticator-qr').count() === 0)
    await capture(page, 'login-verify')
    answer = await submit(page, wrong(second.secret), '/mfa/verify')
    await page.getByText('Invalid MFA code.').waitFor()
    check('existing login: wrong code refused', answer.status === 422)
    answer = await submit(page, totp(second.secret), '/mfa/verify')
    check('existing login: correct code', answer.status === 200)
    await dashboard(page)

    await signOut(page)
    await toMfa(page, user.email)
    await button(page, 'Use a recovery code').click()
    await field(page).fill(recovery[0])
    answer = await answerOf(page, '/mfa/recovery', () => button(page, 'Verify').click())
    check('existing login: recovery code', answer.status === 200)
    await dashboard(page)

    console.log('waiting 61 s for the MFA rate limit window')
    await page.waitForTimeout(61000)
    await go(page, '/profile')
    await button(page, 'Replace authenticator').click()
    const dialog = page.getByRole('dialog')
    await dialog.locator('input[autocomplete="current-password"]').fill(password)
    await dialog.locator('input[autocomplete="one-time-code"]').fill(totp(second.secret))
    const replacement = (await answerOf(page, '/mfa/setup', () => dialog.locator('button[type="submit"]').click())).body.data
    await page.getByTestId('authenticator-qr').waitFor()
    check('rotation: new key issued after password and code', replacement.secret !== second.secret)
    await capture(page, 'rotate')
    await field(page).fill(totp(replacement.secret))
    answer = await answerOf(page, '/mfa/confirm', () => button(page, 'Activate new authenticator').click())
    check('rotation: new authenticator activated', answer.status === 200 && answer.body.data.recovery_codes.length === 10)
    await button(page, 'I have saved these codes').click()
    await signOut(page)
    await toMfa(page, user.email)
    answer = await submit(page, totp(second.secret), '/mfa/verify')
    check('rotation: the earlier key no longer signs in', answer.status === 422)
    answer = await submit(page, totp(replacement.secret), '/mfa/verify')
    check('rotation: the new key signs in', answer.status === 200)
    await dashboard(page)
    const kept = await page.evaluate(() => JSON.stringify([localStorage, sessionStorage]))
    check('no key kept in browser storage or request URLs', ![first, second, replacement].some((item) => kept.includes(item.secret) || urls.some((url) => url.includes(item.secret))))

    await signOut(page)
    await toMfa(page, user.email)
    for (let attempt = 0; attempt < 12 && (await api(page, 'POST', '/api/v1/auth/platform/mfa/verify', { code: wrong(replacement.secret) })).status !== 429; attempt++);
    answer = await submit(page, totp(replacement.secret), '/mfa/verify')
    await page.getByText('Too many attempts.', { exact: false }).waitFor()
    check('rate limit has a clear message', answer.status === 429)
    await button(page, 'Back to sign in').click()
    await page.waitForURL(`${ORIGIN}/login`)
    await page.locator('input[autocomplete="username"]').waitFor()
    check('back to sign in ends the session', (await api(page, 'GET', '/api/v1/auth/platform/session')).status === 401)

    const other = await open()
    await other.setViewportSize({ width: 390, height: 844 })
    await other.emulateMedia({ colorScheme: 'dark' })
    await toMfa(other, fixtures.legacy.email)
    await setUp(other)
    await capture(other, 'setup-dark', 390)
    for (const [locale, text] of [['hi', 'कुंजी कॉपी करें'], ['gu', 'કી કૉપી કરો']]) {
      await other.evaluate((next) => localStorage.setItem('transportpro-super-admin-ui', JSON.stringify({ state: { theme: 'dark', locale: next }, version: 0 })), locale)
      await other.reload()
      await other.locator('button').first().waitFor()
      await other.locator('main button, form button').first().click()
      await other.getByTestId('authenticator-qr').waitFor()
      check(`setup screen translated (${locale})`, await other.getByRole('button', { name: text }).count() === 1)
      await capture(other, `setup-${locale}`, 390)
    }
  }
  const unexpected = blocked.filter((url) => !url.startsWith('https://fonts.googleapis.com/'))
  check('only the known Google Fonts link was attempted off-origin, and blocked', unexpected.length === 0, unexpected.join(', ') || `${blocked.length} font requests blocked`)
  check('no page errors', pageErrors.length === 0, pageErrors.join(' | '))
} catch (error) {
  check('script completed', false, error.message)
  const pages = browser.contexts().flatMap((context) => context.pages())
  for (const [index, page] of pages.entries()) await page.screenshot({ path: join(work, `failure-mfa-${index}.png`), fullPage: true }).catch(() => {})
} finally {
  await browser.close()
  writeFileSync(join(evidence, `results-${phase}.json`), `${JSON.stringify({ ran_at: new Date().toISOString(), origin: ORIGIN, passed: results.filter((r) => r.ok).length, failed: results.filter((r) => !r.ok).length, results }, null, 2)}\n`)
  console.log(`\n${results.filter((r) => r.ok).length} passed, ${results.filter((r) => !r.ok).length} failed`)
  process.exitCode = results.every((r) => r.ok) ? 0 : 1
}
