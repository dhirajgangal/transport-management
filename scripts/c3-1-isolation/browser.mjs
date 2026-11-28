// C3.1 live checks: support permissions, B1-S1 and B1-S2, against the isolated web server only.
// Run through run.sh: `browser browser.mjs <phase>` with phase support | binding.
import { execFileSync } from 'node:child_process'
import { readFileSync, writeFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import { connect } from 'node:net'
import { join } from 'node:path'

const ORIGIN = 'http://127.0.0.1:4187'
const CANARY = 33999
const { C31_PASSWORD: password, C31_WORK: work, C31_REPO: repo } = process.env
if (!password || !work || !repo) { console.error('ISOLATION GUARD: start this through run.sh'); process.exit(97) }
const require = createRequire(join(repo, 'super-admin/package.json'))
const { chromium } = require('@playwright/test')
const phase = process.argv[2]
const ids = JSON.parse(readFileSync(join(work, '../fixtures.json'), 'utf8'))
const evidence = join(repo, 'docs/admin-audit/evidence/c3-1')

const results = []
const blocked = []
const pageErrors = []
const uiWrites = []
const check = (name, ok, detail = '') => {
  results.push({ name, ok: Boolean(ok), detail: String(detail) })
  console.log(`${ok ? 'PASS' : 'FAIL'}  ${name}${detail === '' ? '' : `  [${detail}]`}`)
}

// The network rule of this process: only the web port is reachable.
const osRefusal = await new Promise((resolve) => {
  const socket = connect({ host: '127.0.0.1', port: CANARY })
  socket.once('connect', () => { socket.destroy(); resolve('connected') })
  socket.once('error', (error) => resolve(error.code))
})
check('OS rule refuses a port other than the web port', osRefusal === 'EPERM', osRefusal)

const browser = await chromium.launch({ channel: 'chrome', headless: true })
const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, locale: 'en-IN', timezoneId: 'Asia/Kolkata' })
await context.route('**/*', (route) => {
  const url = new URL(route.request().url())
  if (url.origin === ORIGIN) return route.continue()
  blocked.push(url.href)
  return route.abort('blockedbyclient')
})
const page = await context.newPage()
page.setDefaultTimeout(15000)
page.on('pageerror', (error) => pageErrors.push(error.message))
let deliberate = false
page.on('request', (request) => {
  const path = new URL(request.url()).pathname
  if (!deliberate && path.startsWith('/api/v1/platform/') && request.method() !== 'GET') uiWrites.push(`${request.method()} ${path}`)
})

const settle = async () => {
  await page.waitForLoadState('networkidle')
  await page.locator('main h1').first().waitFor()
  await page.evaluate(() => document.fonts.ready)
}
const open = async (path) => { await page.goto(ORIGIN + path); await settle() }
// Client-side navigation keeps the page, so theme and language stay as chosen.
const select = async (testId, value) => {
  const control = page.getByTestId(testId)
  if (await control.inputValue() === value) return
  const saved = page.waitForResponse((response) => response.request().method() === 'PATCH')
  await control.selectOption(value)
  const response = await saved
  check(`preference ${testId}=${value} saved`, response.ok(), response.status())
}
// On wide screens the shell scrolls inside the parent of <main>, so the viewport is stretched to capture the whole screen.
const shot = async (name, locale, theme, width) => {
  const size = page.viewportSize()
  const box = await page.locator('main').first().evaluate((main) => {
    const scroller = main.parentElement
    scroller.scrollTo(0, 0)
    window.scrollTo(0, 0)
    const scrolls = getComputedStyle(scroller).overflowY === 'auto'
    return { main: main.scrollWidth - main.clientWidth, page: document.documentElement.scrollWidth - window.innerWidth, hidden: scrolls ? scroller.scrollHeight - scroller.clientHeight : 0 }
  })
  check(`no horizontal overflow: ${name} ${locale} ${theme} ${width}`, box.main <= 0 && box.page <= 0, `main ${box.main}, page ${box.page}`)
  if (box.hidden > 0) await page.setViewportSize({ width: size.width, height: size.height + box.hidden })
  await page.screenshot({ path: join(evidence, `${name}-${locale}-${theme}-${width}.png`), fullPage: true, animations: 'disabled' })
  if (box.hidden > 0) await page.setViewportSize(size)
}
const api = async (method, path, body) => {
  deliberate = true
  const answer = await page.evaluate(async ({ method, path, body }) => {
    const row = document.cookie.split('; ').find((part) => part.startsWith('XSRF-TOKEN='))
    const response = await fetch(path, {
      method, credentials: 'include', body: body ? JSON.stringify(body) : undefined,
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': row ? decodeURIComponent(row.slice(11)) : '' },
    })
    return { status: response.status, body: await response.json().catch(() => null) }
  }, { method, path, body })
  deliberate = false
  return answer
}
const login = async (email) => {
  await page.goto(`${ORIGIN}/login`)
  await page.locator('input[autocomplete="username"]').fill(email)
  await page.locator('input[autocomplete="current-password"]').fill(password)
  await page.locator('button[type="submit"]').click()
  await page.waitForURL(`${ORIGIN}/`)
  await settle()
}
const disabled = async (name, locator) => {
  const count = await locator.count()
  check(name, count === 1 && await locator.isDisabled(), count === 1 ? '' : `matched ${count}`)
}
const notice = async (name) => check(`${name}: read-only notice shown`, await page.getByTestId('read-only-notice').first().isVisible())

const screens = [
  ['companies', '/companies'],
  ['company-create', '/companies/new'],
  ['company-detail', `/companies/${ids.a.company}`],
  ['plans', '/plans'],
  ['plan-create', '/plans/new'],
  ['plan-detail', `/plans/${ids.plans.growth}`],
  ['subscription-detail', `/subscriptions/${ids.a.company}`],
  ['billing', `/subscriptions/${ids.a.company}/billing`],
  ['invoice-detail', `/subscriptions/${ids.a.company}/invoices/${ids.a.invoice_paid}`],
]

try {
  if (phase === 'support') {
    await login('c31-support@transportpro.test')
    const session = await api('GET', '/api/v1/auth/platform/session')
    check('session reports the support role', session.body?.data?.user?.platform_role === 'support', session.body?.data?.user?.platform_role)

    for (const theme of ['light', 'dark']) {
      await select('theme-switch', theme)
      for (const [name, path] of screens) {
        await open(path)
        await select('theme-switch', theme)
        if (theme === 'light') {
          if (name === 'companies') {
            check('companies: no link to the create form', await page.locator('a[href="/companies/new"]').count() === 0)
            await disabled('companies: Create disabled', page.locator('main button', { hasText: /create|add/i }))
          }
          if (name === 'company-create') {
            await notice(name)
            await disabled('company-create: Save disabled', page.locator('main button[type="submit"]'))
            await page.locator('main form input:not([disabled])').first().press('Enter')
          }
          if (name === 'company-detail') {
            await notice(name)
            const buttons = page.locator('[data-testid^="company-"]:is(button)')
            const states = await buttons.evaluateAll((all) => all.map((button) => `${button.dataset.testid}:${button.disabled}`))
            check('company-detail: lifecycle buttons disabled', states.length > 0 && states.every((state) => state.endsWith(':true')), states.join(' '))
          }
          if (name === 'plans') await disabled('plans: Create disabled', page.getByTestId('create-plan'))
          if (name === 'plan-create') { await notice(name); await disabled('plan-create: Save disabled', page.getByTestId('save-plan')) }
          if (name === 'plan-detail') {
            await notice(name)
            await disabled('plan-detail: Save version disabled', page.getByTestId('save-version'))
            const states = await page.locator('[data-testid="archive-plan"], [data-testid="activate-plan"]').evaluateAll((all) => all.map((button) => button.disabled))
            check('plan-detail: status button disabled', states.length > 0 && states.every(Boolean), states.join(' '))
            const enabled = await page.locator('main button:enabled').allInnerTexts()
            check('plan-detail: no enabled save button', !enabled.some((text) => /save/i.test(text)), enabled.join(' | '))
          }
          if (name === 'subscription-detail') {
            await notice(name)
            await page.getByTestId('plan-change-id').fill(String(ids.a.request))
            for (const control of ['extend-trial', 'suspend-subscription', 'reactivate-subscription', 'apply-plan-change', 'enable-enforcement']) {
              await disabled(`subscription-detail: ${control} disabled`, page.getByTestId(control))
            }
          }
          if (name === 'billing') check('billing: support can read records', await page.getByText('C31-REF-LINKED').count() === 1)
          if (name === 'invoice-detail') check('invoice-detail: support can read the linked payment', await page.getByText('C31-REF-LINKED').count() === 1)
        }
        await shot(`support-${name}`, 'en', theme, 1440)
      }
    }

    for (const locale of ['hi', 'gu']) {
      await open(`/companies/${ids.a.company}`)
      await select('language-switch', locale)
      await settle()
      const text = await page.getByTestId('read-only-notice').first().innerText()
      check(`read-only notice translated (${locale})`, !text.startsWith('Your platform role'), text)
      await shot('support-company-detail', locale, 'dark', 1440)
    }
    await select('language-switch', 'en')
    await page.setViewportSize({ width: 390, height: 844 })
    for (const [name, path] of screens.filter(([name]) => ['subscription-detail', 'billing'].includes(name))) {
      await open(path)
      await shot(`support-${name}`, 'en', 'dark', 390)
    }
    await page.setViewportSize({ width: 1440, height: 900 })

    check('UI sent no platform write during the support session', uiWrites.length === 0, uiWrites.join(', '))

    await open('/')
    const company = ids.a.company
    const subscription = ids.a.subscription
    const plan = ids.plans.growth
    const writes = [
      ['POST', '/companies', { company_name: 'C31 Refused' }],
      ['POST', `/companies/${company}/activate`],
      ['POST', `/companies/${company}/suspend`, { reason: 'C31 refused' }],
      ['POST', `/companies/${company}/reactivate`],
      ['POST', '/saas/features', { code: 'c31.refused', name: 'Refused', availability: 'planned' }],
      ['POST', '/saas/plans', { code: 'C31_REFUSED', name: 'Refused' }],
      ['PATCH', `/saas/plans/${plan}`, { name: 'Refused' }],
      ['POST', `/saas/plans/${plan}/versions`, {}],
      ['POST', `/saas/companies/${company}/enable-enforcement`],
      ['POST', `/saas/subscriptions/${subscription}/extend-trial`, { extra_days: 7 }],
      ['POST', `/saas/subscriptions/${subscription}/suspend`],
      ['POST', `/saas/subscriptions/${subscription}/reactivate`],
      ['POST', `/saas/plan-change-requests/${ids.a.request}/apply`],
      ['POST', `/saas/companies/${company}/plan-change-requests/${ids.a.request}/apply`],
    ]
    for (const [method, path, body] of writes) {
      const answer = await api(method, `/api/v1/platform${path}`, body)
      check(`support refused: ${method} ${path}`, answer.status === 403 && answer.body?.error?.code === 'platform_role_forbidden', `${answer.status} ${answer.body?.error?.code}`)
    }
  }

  if (phase === 'binding') {
    await login('c31-admin@transportpro.test')
    await select('theme-switch', 'light')
    await open(`/companies/${ids.a.company}`)
    check('super admin: no read-only notice', await page.getByTestId('read-only-notice').count() === 0)
    check('super admin: suspend enabled', await page.getByTestId('company-suspend').isEnabled())
    await shot('admin-company-detail', 'en', 'light', 1440)

    // B1-S2 first, while the fixtures are untouched.
    const history = await api('GET', `/api/v1/platform/saas/companies/${ids.a.company}/billing`)
    const links = Object.fromEntries((history.body?.data?.payments ?? []).map((payment) => [payment.provider_reference, payment.saas_invoice_id]))
    check('B1-S2: billing response carries the invoice link', JSON.stringify(links) === JSON.stringify({ 'C31-REF-UNLINKED': null, 'C31-REF-LINKED': ids.a.invoice_paid }), JSON.stringify(links))
    for (const theme of ['light', 'dark']) {
      await open(`/subscriptions/${ids.a.company}/billing`)
      await select('theme-switch', theme)
      const linked = page.getByTestId(`payment-invoice-${ids.a.payment_linked}`)
      const unlinked = page.getByTestId(`payment-invoice-${ids.a.payment_unlinked}`)
      check(`B1-S2 ${theme}: linked payment shows its invoice`, (await linked.innerText()).trim() === 'C31-A-0001', await linked.innerText())
      check(`B1-S2 ${theme}: unlinked payment says so`, (await unlinked.innerText()).trim() === 'Not linked to an invoice', await unlinked.innerText())
      check(`B1-S2 ${theme}: other company's payment absent`, !(await page.locator('main').innerText()).includes('C31-REF-BETA'))
      await shot('admin-billing', 'en', theme, 1440)

      await linked.locator('a').click()
      await page.getByRole('heading', { level: 1, name: /C31-A-0001/ }).waitFor()
      await settle()
      let text = await page.locator('main').innerText()
      check(`B1-S2 ${theme}: paid invoice shows only its payment`, text.includes('C31-REF-LINKED') && !text.includes('C31-REF-UNLINKED'))
      await shot('admin-invoice-paid', 'en', theme, 1440)

      await open(`/subscriptions/${ids.a.company}/invoices/${ids.a.invoice_open}`)
      text = await page.locator('main').innerText()
      check(`B1-S2 ${theme}: invoice without a payment shows none`, text.includes('C31-A-0002') && !text.includes('C31-REF'))
      await shot('admin-invoice-open', 'en', theme, 1440)

      await open(`/subscriptions/${ids.a.company}`)
      const latest = page.locator('dl', { hasText: 'C31-A-0002' })
      const latestText = (await latest.innerText()).replaceAll('\n', ' ')
      check(`B1-S2 ${theme}: latest-invoice card borrows no payment`, !/verified|pending/i.test(latestText), latestText)
      await shot('admin-subscription-detail', 'en', theme, 1440)
    }
    await open(`/subscriptions/${ids.a.company}/invoices/${ids.b.invoice_paid}`)
    const foreign = await page.locator('main').innerText()
    check("B1-S2: another company's invoice ID shows nothing", !foreign.includes('C31-B-0001') && !foreign.includes('C31-REF'))

    await open(`/subscriptions/${ids.a.company}`)
    await select('theme-switch', 'light')
    const apply = async (companyId, requestId) => {
      await open(`/subscriptions/${companyId}`)
      await page.getByTestId('plan-change-id').fill(String(requestId))
      await page.getByTestId('apply-plan-change').click()
      const dialog = page.getByRole('dialog')
      const body = (await dialog.innerText()).replaceAll('\n', ' ')
      const answered = page.waitForResponse((response) => response.request().method() === 'POST' && response.url().includes('/apply'))
      await dialog.getByRole('button', { name: 'Confirm' }).click()
      const response = await answered
      await dialog.waitFor({ state: 'hidden' })
      await settle()
      const alert = page.locator('main [role="alert"]')
      return { body, status: response.status(), path: new URL(response.url()).pathname, payload: await response.json(), alert: await alert.count() ? await alert.first().innerText() : '' }
    }

    const cross = await apply(ids.a.company, ids.b.request)
    check('B1-S1: dialog names the company and request', cross.body.includes(`${ids.a.company} ·`) && cross.body.includes(String(ids.b.request)), cross.body)
    check('B1-S1: request sent to the company-bound path', cross.path === `/api/v1/platform/saas/companies/${ids.a.company}/plan-change-requests/${ids.b.request}/apply`, cross.path)
    check("B1-S1: B's request from A's page is not found", cross.status === 404 && cross.payload.error?.code === 'plan_change_not_found', `${cross.status} ${cross.payload.error?.code}`)
    check('B1-S1: refusal shown to the operator', cross.alert.includes('not found for this company'), cross.alert)
    await shot('admin-apply-other-company', 'en', 'light', 1440)
    const missing = await apply(ids.a.company, 999999)
    check('B1-S1: a missing ID answers the same as a foreign one', missing.status === cross.status && JSON.stringify(missing.payload.error) === JSON.stringify(cross.payload.error))

    const stale = await apply(ids.c.company, ids.c.request)
    check('B1-S1: superseded subscription refused', stale.status === 409 && stale.payload.error?.code === 'subscription_changed', `${stale.status} ${stale.payload.error?.code}`)
    await shot('admin-apply-superseded', 'en', 'light', 1440)
    await select('theme-switch', 'dark')
    const staleDark = await apply(ids.c.company, ids.c.request)
    check('B1-S1: superseded refusal repeats', staleDark.status === 409, staleDark.status)
    await shot('admin-apply-superseded', 'en', 'dark', 1440)

    const before = uiWrites.length
    await open(`/subscriptions/${ids.a.company}`)
    await page.getByTestId('plan-change-id').fill('abc')
    await page.getByTestId('apply-plan-change').click()
    await page.getByRole('dialog').getByRole('button', { name: 'Confirm' }).click()
    await page.locator('main [role="alert"]').first().waitFor()
    check('B1-S1: malformed ID is not sent', uiWrites.length === before && (await page.locator('main [role="alert"]').first().innerText()).includes('could not be verified'))

    const legacy = await api('POST', `/api/v1/platform/saas/plan-change-requests/${ids.a.request}/apply`)
    check('B1-S1: replaced global route answers 410', legacy.status === 410 && legacy.body?.error?.code === 'route_replaced', `${legacy.status} ${legacy.body?.error?.code}`)

    await select('theme-switch', 'light')
    const own = await apply(ids.a.company, ids.a.request)
    check("B1-S1: A's own request applies", own.status === 200 && own.alert === '', own.status)
    await shot('admin-apply-success', 'en', 'light', 1440)
    const again = await apply(ids.a.company, ids.a.request)
    check('B1-S1: second apply refused', again.status === 422 && again.payload.error?.code === 'subscription_plan_change_invalid', `${again.status} ${again.payload.error?.code}`)
  }

  deliberate = true
  const outside = await page.evaluate(async (url) => fetch(url).then(() => 'sent', () => 'blocked'), `http://127.0.0.1:${CANARY}/`)
  check('browser guard blocks a request to another port', outside === 'blocked' && blocked.some((url) => url.includes(`:${CANARY}`)), outside)
  // index.html also links a Google Fonts stylesheet (present since the first commit). It stays blocked
  // here, so weights 500 and 700 use the browser's substitute in these captures.
  const fonts = blocked.filter((url) => url.startsWith('https://fonts.googleapis.com/'))
  const unexpected = blocked.filter((url) => !fonts.includes(url) && !url.includes(`:${CANARY}`))
  check('only the known Google Fonts link and the canary were attempted off-origin, all blocked', unexpected.length === 0, unexpected.join(', ') || `${fonts.length} font requests blocked`)
  check('no page errors', pageErrors.length === 0, pageErrors.join(' | '))
} catch (error) {
  check('script completed', false, error.message)
  await page.screenshot({ path: join(work, `failure-${phase}.png`), fullPage: true }).catch(() => {})
} finally {
  await browser.close()
  writeFileSync(join(evidence, `results-${phase}.json`), `${JSON.stringify({ phase, ran_at: new Date().toISOString(), origin: ORIGIN, passed: results.filter((r) => r.ok).length, failed: results.filter((r) => !r.ok).length, results }, null, 2)}\n`)
  console.log(`\n${results.filter((r) => r.ok).length} passed, ${results.filter((r) => !r.ok).length} failed`)
  process.exitCode = results.every((r) => r.ok) ? 0 : 1
}
