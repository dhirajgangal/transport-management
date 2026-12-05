/// <reference types="jest" />
/**
 * Screen tests for the account transfer form, rendered with React Native Testing Library. The network
 * (fetch) and secure storage are replaced; the API client, session store, identity boundary, mutation
 * guard and saved-transfer logic are the real ones. This is not a device or emulator test.
 */
import { QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react-native';

import { EntryForm } from '@/features/accounting/EntryForm';
import { sendNewTransfer, type PendingTransfer } from '@/features/accounting/pendingTransfer';
import i18n from '@/i18n';
import { secureStore } from '@/security/secureStore';
import { appQueryClient, transitionIdentity } from '@/session/identityBoundary';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { useSessionStore } from '@/stores/sessionStore';

const mockValues = new Map<string, string>();
const mockRouter = { back: jest.fn(), push: jest.fn(), replace: jest.fn() };
const mockFetch = jest.fn();

jest.mock('@/components/DateField', () => {
  const { TextInput } = jest.requireActual('react-native');
  return { DateField: ({ label, value, onChange }: { label: string; value: string; onChange: (v: string) => void }) => <TextInput accessibilityLabel={label} value={value} onChangeText={onChange} /> };
});
jest.mock('expo-router', () => ({ useRouter: () => mockRouter, usePreventRemove: () => jest.fn() }));
jest.mock('react-native-safe-area-context', () => ({ useSafeAreaInsets: () => ({ top: 0, bottom: 0, left: 0, right: 0 }) }));
jest.mock('@/config/env', () => ({ apiBaseUrl: 'http://api.test' }));
jest.mock('@/security/secureStore', () => ({ secureStore: { get: jest.fn(), set: jest.fn(), remove: jest.fn() } }));
jest.mock('@/api/runtime', () => {
  const { createApiClient } = jest.requireActual<typeof import('@/api/client')>('@/api/client');
  const { getActiveCompanyId } = jest.requireActual<typeof import('@/api/companyContext')>('@/api/companyContext');
  const identity = jest.requireActual<typeof import('@/session/identityBoundary')>('@/session/identityBoundary');
  void identity;
  return {
    api: createApiClient({
      baseUrl: 'http://api.test',
      getToken: async () => 'test-token',
      getCompanyId: getActiveCompanyId,
      fetchImpl: (...args: unknown[]) => mockFetch(...args),
    }),
  };
});
jest.mock('@/features/documents/privateFile', () => ({ clearPrivateAttachmentCache: jest.fn(async () => undefined) }));
jest.mock('@/database/client', () => ({ appDatabaseExecutor: () => null }));

// ---- A small stand-in for the transfer API, answering with the shapes Laravel returns. ----

type Body = PendingTransfer['body'];
type Answer = { status: number; body: unknown; headers?: Record<string, string> };
type Call = { method: string; path: string; body?: Body; key: string | null };

const calls: Call[] = [];
const posted = new Map<string, Record<string, unknown>>();
const cancelled = new Set<string>();
let scripted: ((call: Call) => Answer | Promise<Answer>)[] = [];

const ok = (data: unknown, status = 200): Answer => ({ status, body: { success: true, data } });
const refused = (status: number, code: string, message = 'Server message.', headers?: Record<string, string>): Answer =>
  ({ status, body: { success: false, error: { code, message } }, headers });
const lost = () => Promise.reject(new TypeError('Network request failed'));

/** Replaces the next answer to a transfer request. */
function next(handler: (call: Call) => Answer | Promise<Answer>) {
  scripted.push(handler);
}

function store(body: Body): Record<string, unknown> {
  const transfer = {
    id: posted.size + 1, company_id: 2, ...body, amount: Number(body.amount).toFixed(2),
    transfer_date: `${body.transfer_date}T00:00:00.000000Z`,
  };
  posted.set(body.client_uuid, transfer);
  return transfer;
}

function standard(call: Call): Answer {
  const [, , , uuid, action] = call.path.split('/');
  if (call.method === 'POST' && !uuid) {
    if (cancelled.has(call.body!.client_uuid)) return refused(409, 'transfer_cancelled');
    return ok({ transfer: posted.get(call.body!.client_uuid) ?? store(call.body!) }, 201);
  }
  if (action === 'cancel') {
    if (posted.has(uuid)) return ok({ state: 'posted', client_uuid: uuid, transfer: posted.get(uuid) });
    cancelled.add(uuid);
    return ok({ state: 'cancelled', client_uuid: uuid });
  }
  if (posted.has(uuid)) return ok({ transfer: posted.get(uuid) });
  return cancelled.has(uuid) ? refused(409, 'transfer_cancelled') : refused(404, 'transfer_not_found');
}

async function serve(url: string, init: { method: string; headers: Headers; body?: string }) {
  const path = url.replace('http://api.test', '');
  let answer: Answer;
  if (path === '/masters/dropdowns') answer = ok({ options: {} });
  else if (path === '/accounting/payment-accounts') {
    answer = ok({ payment_accounts: [{ id: 1, name: 'QA bank' }, { id: 2, name: 'QA cash' }] });
  } else {
    const call = { method: init.method, path, body: init.body ? (JSON.parse(init.body) as Body) : undefined, key: init.headers.get('Idempotency-Key') };
    calls.push(call);
    answer = await (scripted.shift() ?? standard)(call);
  }
  return {
    ok: answer.status < 400, status: answer.status, headers: new Headers(answer.headers),
    text: async () => (typeof answer.body === 'string' ? answer.body : JSON.stringify(answer.body)),
  };
}

const gates: (() => void)[] = [];
const postings = () => calls.filter((call) => call.method === 'POST' && call.path === '/accounting/payment-account-transfers');
const cancellations = () => calls.filter((call) => call.path.endsWith('/cancel'));
const savedKeys = () => [...mockValues.keys()].filter((key) => key.startsWith('tp.pendingTransfer.'));
const savedRecord = () => JSON.parse(mockValues.get(savedKeys()[0])!) as PendingTransfer;

// ---- Session and screen helpers. ----

function signIn() {
  const membership = {
    id: 1, role: 'owner', status: 'active', permissions: ['accounting.manage'], accepted_at: null,
    company: { id: 2, uuid: 'company-2', name: 'QA', code: 'QA', status: 'active', timezone: 'Asia/Kolkata', currency: 'INR' },
  };
  transitionIdentity({ userId: 7, companyId: 2 });
  useSessionStore.setState({
    booting: false, sessionCoherent: true, destination: 'home', active: membership, memberships: [membership],
    user: {
      id: 7, name: 'QA Owner', email: 'qa@example.test', mobile: null, locale: 'en', preferred_theme: 'light',
      status: 'active', is_platform_admin: false, platform_role: null, mfa_enabled: false, last_login_at: null,
    },
  });
}

beforeEach(() => {
  mockValues.clear();
  calls.length = 0;
  posted.clear();
  cancelled.clear();
  scripted = [];
  Object.values(mockRouter).forEach((fn) => fn.mockReset());
  mockFetch.mockReset().mockImplementation(serve);
  jest.mocked(secureStore.get).mockReset().mockImplementation(async (key) => mockValues.get(key) ?? null);
  jest.mocked(secureStore.set).mockReset().mockImplementation(async (key, value) => { mockValues.set(key, value); });
  jest.mocked(secureStore.remove).mockReset().mockImplementation(async (key) => { mockValues.delete(key); });
  useConnectivityStore.setState({ online: true });
  signIn();
});

afterEach(() => {
  gates.splice(0).forEach((release) => release());
  jest.restoreAllMocks();
  appQueryClient.clear();
});

function open() {
  return render(
    <QueryClientProvider client={appQueryClient}>
      <EntryForm kind="transfer" />
    </QueryClientProvider>,
  );
}

const button = (name: string) => screen.getByRole('button', { name });
const press = (name: string) => fireEvent.press(button(name));
const field = (label: 'Amount' | 'Entry date') => screen.getByLabelText(label);
const noForm = () => expect(screen.queryByLabelText('Amount')).toBeNull();
const setOnline = (online: boolean) => act(async () => useConnectivityStore.getState().setOnline(online));

/** Stops the device clock and the monotonic clock, and moves them together. */
function freezeClocks() {
  const start = Date.now();
  let passed = 0;
  jest.spyOn(Date, 'now').mockImplementation(() => start + passed);
  jest.spyOn(performance, 'now').mockImplementation(() => passed);
  return { set: (ms: number) => { passed = ms; } };
}

/** Two taps delivered to the same handler before the screen can re-render, as a fast double tap is. */
async function doubleTap(name: string) {
  type Fiber = { memoizedProps?: { onPress?: () => void }; return: Fiber | null };
  let fiber = (button(name) as unknown as { unstable_fiber: Fiber | null }).unstable_fiber;
  while (fiber && typeof fiber.memoizedProps?.onPress !== 'function') fiber = fiber.return;
  const onPress = fiber?.memoizedProps?.onPress;
  if (!onPress) throw new Error(`no press handler for ${name}`);
  await act(async () => {
    onPress();
    onPress();
  });
}

async function openForm() {
  const view = await open();
  await screen.findByRole('button', { name: /^From: / });
  await waitFor(() => expect(appQueryClient.isFetching()).toBe(0));
  return view;
}

async function openCard() {
  const view = await open();
  await screen.findByText('Unconfirmed transfer');
  await screen.findByText(/From: QA bank/);
  return view;
}

async function fill({ from = 'QA bank', to = 'QA cash', amount = '16.00', date = '2026-11-28' } = {}) {
  if (from) await choose('From', from);
  if (to) await choose('To', to);
  await fireEvent.changeText(field('Amount'), amount);
  await fireEvent.changeText(field('Entry date'), date);
}

async function choose(label: string, option: string) {
  await fireEvent.press(screen.getByRole('button', { name: new RegExp(`^${label}: `) }));
  await fireEvent.press(screen.getAllByText(option).at(-1)!);
}

async function submit(values?: Parameters<typeof fill>[0]) {
  await fill(values);
  await press('Save');
  await press('Confirm');
}

/** Leaves one unconfirmed transfer in storage, as an earlier session would. */
async function seedPending() {
  next(lost);
  await sendNewTransfer({ fromAccountId: '1', toAccountId: '2', amount: '16.00', date: '2026-11-28' }).catch(() => undefined);
  const record = savedRecord();
  calls.length = 0;
  return record;
}

/** The form is back, empty, and Save asks for the fields again rather than offering a confirmation. */
async function expectClearedForm() {
  await waitFor(() => expect(field('Amount').props.value).toBe(''));
  expect(field('Entry date').props.value).toBe('');
  expect(screen.queryByText('Unconfirmed transfer')).toBeNull();
  const before = postings().length;
  await press('Save');
  expect(screen.getByText('This field is required.')).toBeOnTheScreen();
  expect(screen.queryByRole('button', { name: 'Confirm' })).toBeNull();
  expect(postings()).toHaveLength(before);
}

function held() {
  let release!: () => void;
  const gate = new Promise<void>((resolve) => { release = resolve; });
  next(async (call) => {
    await gate;
    return standard(call);
  });
  gates.push(release);
  return release;
}

// ---- Tests ----

describe('transfer form', () => {
  it('offers both account rows and an empty form', async () => {
    await openForm();
    expect(field('Amount').props.value).toBe('');
    expect(button('Save')).toBeEnabled();
    expect(calls).toHaveLength(0);
  });

  it('names the source and destination choices', async () => {
    await openForm();
    expect(screen.getByText('From')).toBeOnTheScreen();
    expect(screen.getByText('To')).toBeOnTheScreen();
    await choose('From', 'QA bank');
    await choose('To', 'QA cash');
    expect(screen.getByRole('button', { name: 'From: QA bank' })).toBeOnTheScreen();
    expect(screen.getByRole('button', { name: 'To: QA cash' })).toBeOnTheScreen();
  });

  it.each([
    ['nothing entered', { from: '', to: '', amount: '', date: '' }, 'This field is required.'],
    ['no source', { from: '' }, 'This field is required.'],
    ['no destination', { to: '' }, 'This field is required.'],
    ['no amount', { amount: '' }, 'This field is required.'],
    ['no date', { date: '' }, 'This field is required.'],
    ['one account twice', { to: 'QA bank' }, 'Choose two different accounts.'],
    ['a zero amount', { amount: '0' }, /Enter an amount above zero/],
    ['three decimals', { amount: '1.001' }, /Enter an amount above zero/],
    ['a wrong date format', { date: '28-11-2026' }, /Enter an amount above zero/],
  ])('rejects %s without saving or sending', async (_name, values, message) => {
    await openForm();
    await fill(values);
    await press('Save');
    expect(screen.getByText(message)).toBeOnTheScreen();
    expect(screen.queryByRole('button', { name: 'Confirm' })).toBeNull();
    expect(calls).toHaveLength(0);
    expect(secureStore.set).not.toHaveBeenCalled();
  });

  it('sends nothing when the confirmation is dismissed', async () => {
    await openForm();
    await fill();
    await press('Save');
    await press('Cancel');
    expect(calls).toHaveLength(0);
    expect(savedKeys()).toHaveLength(0);
  });

  it('posts one confirmed transfer, leaves the screen and clears the form', async () => {
    await openForm();
    await submit();
    await waitFor(() => expect(mockRouter.back).toHaveBeenCalledTimes(1));
    expect(postings()).toHaveLength(1);
    expect(postings()[0].body).toEqual({
      amount: '16.00', client_uuid: postings()[0].key, from_payment_account_id: 1, to_payment_account_id: 2, transfer_date: '2026-11-28',
    });
    expect(savedKeys()).toHaveLength(0);
    await expectClearedForm();
  });

  it('sends nothing while offline', async () => {
    await openForm();
    await setOnline(false);
    await fill();
    await press('Save');
    expect(screen.getByText(i18n.t('ops.offline'))).toBeOnTheScreen();
    expect(screen.queryByRole('button', { name: 'Confirm' })).toBeNull();
    expect(calls).toHaveLength(0);
  });

  it.each(['Send again', 'Check status', 'Discard'])('refuses %s on a saved transfer while offline', async (action) => {
    await seedPending();
    await openCard();
    await setOnline(false);
    await press(action);
    expect(screen.getByText(i18n.t('ops.offline'))).toBeOnTheScreen();
    expect(screen.queryByRole('button', { name: 'Confirm' })).toBeNull();
    expect(calls).toHaveLength(0);
    expect(savedKeys()).toHaveLength(1);
  });

  it('disables Save while sending and keeps the form until the answer arrives', async () => {
    await openForm();
    const release = held();
    await submit();
    await waitFor(() => expect(postings()).toHaveLength(1));
    expect(button('Save')).toBeDisabled();
    expect(button('Save')).toBeBusy();
    expect(field('Amount').props.value).toBe('16.00');
    expect(screen.queryByText('Unconfirmed transfer')).toBeNull();
    await fireEvent.press(button('Save'));
    expect(screen.queryByRole('button', { name: 'Confirm' })).toBeNull();
    release();
    await waitFor(() => expect(mockRouter.back).toHaveBeenCalled());
    expect(postings()).toHaveLength(1);
  });

  it('posts once when Confirm is tapped twice in quick succession', async () => {
    await openForm();
    await fill();
    await press('Save');
    await doubleTap('Confirm');
    await waitFor(() => expect(mockRouter.back).toHaveBeenCalled());
    expect(postings()).toHaveLength(1);
  });

  it('keeps the entered values and shows why, when the server rejects the content itself', async () => {
    await openForm();
    next(() => ({ status: 422, body: { message: 'The amount field format is invalid.', errors: { amount: ['The amount field format is invalid.'] } } }));
    await submit();
    expect(await screen.findByText('The amount field format is invalid.')).toBeOnTheScreen();
    expect(screen.queryByText('Unconfirmed transfer')).toBeNull();
    expect(field('Amount').props.value).toBe('16.00');
    expect(savedKeys()).toHaveLength(0);
  });
});

describe('saved transfer card', () => {
  it('shows a loading state and no form while the saved record is read', async () => {
    await seedPending();
    let release!: () => void;
    const gate = new Promise<void>((resolve) => { release = resolve; });
    jest.mocked(secureStore.get).mockImplementationOnce(async (key) => {
      await gate;
      return mockValues.get(key) ?? null;
    });
    await open();
    expect(screen.getByText('Loading')).toBeOnTheScreen();
    noForm();
    release();
    expect(await screen.findByText('Unconfirmed transfer')).toBeOnTheScreen();
  });

  it('blocks the form while storage cannot be read, and recovers on retry', async () => {
    await seedPending();
    jest.mocked(secureStore.get).mockRejectedValueOnce(new Error('keystore'));
    await open();
    expect(await screen.findByText('Saved transfers cannot be checked right now.')).toBeOnTheScreen();
    noForm();
    await press('Try again');
    expect(await screen.findByText('Unconfirmed transfer')).toBeOnTheScreen();
    expect(calls).toHaveLength(0);
  });

  it('describes the saved transfer, offers three actions and sends nothing by itself', async () => {
    await seedPending();
    await openCard();
    for (const text of [/₹16\.00/, /From: QA bank/, /To: QA cash/, /2026-11-28/, /^Last sent:/]) {
      expect(screen.getByText(text)).toBeOnTheScreen();
    }
    for (const name of ['Send again', 'Check status', 'Discard']) expect(button(name)).toBeEnabled();
    noForm();
    expect(calls).toHaveLength(0);
  });

  it('sends nothing if Send again or Discard is dismissed', async () => {
    await seedPending();
    await openCard();
    for (const name of ['Send again', 'Discard']) {
      await press(name);
      await press('Cancel');
    }
    expect(calls).toHaveLength(0);
    expect(savedKeys()).toHaveLength(1);
  });

  it('resends the same key once, leaves the screen and clears the form', async () => {
    const record = await seedPending();
    await openCard();
    await press('Send again');
    await press('Confirm');
    await waitFor(() => expect(mockRouter.back).toHaveBeenCalledTimes(1));
    expect(postings()).toHaveLength(1);
    expect(postings()[0]).toMatchObject({ key: record.body.client_uuid, body: record.body });
    await waitFor(() => expect(savedKeys()).toHaveLength(0));
    await expectClearedForm();
  });

  it('disables every action while one is running', async () => {
    await seedPending();
    await openCard();
    const release = held();
    await press('Send again');
    await press('Confirm');
    await waitFor(() => expect(postings()).toHaveLength(1));
    // Send again shows "Loading" while it runs.
    for (const name of ['Loading', 'Check status', 'Discard']) expect(button(name)).toBeDisabled();
    await fireEvent.press(button('Check status'));
    await fireEvent.press(button('Discard'));
    release();
    await waitFor(() => expect(mockRouter.back).toHaveBeenCalled());
    expect(calls).toHaveLength(1);
  });

  it.each([
    ['Send again', () => postings()],
    ['Discard', () => cancellations()],
  ])('makes one request when %s is confirmed twice in quick succession', async (name, sent) => {
    await seedPending();
    await openCard();
    await press(name);
    await doubleTap('Confirm');
    await waitFor(() => expect(savedKeys()).toHaveLength(0));
    expect(sent()).toHaveLength(1);
  });

  it('makes one request when Check status is tapped twice in quick succession', async () => {
    await seedPending();
    await openCard();
    await doubleTap('Check status');
    await screen.findByText(/has not posted this transfer yet/);
    expect(calls).toHaveLength(1);
  });

  it('keeps the card when the status check finds nothing', async () => {
    await seedPending();
    await openCard();
    await press('Check status');
    expect(await screen.findByText(/has not posted this transfer yet\. It could still arrive/)).toBeOnTheScreen();
    expect(screen.getByText('Unconfirmed transfer')).toBeOnTheScreen();
    expect(savedKeys()).toHaveLength(1);
    expect(postings()).toHaveLength(0);
  });

  it.each([
    ['Check status finds it posted', 'posted', 'Check status', /already posted/],
    ['Check status finds it cancelled', 'cancelled', 'Check status', /server cancelled this transfer/],
    ['Discard cancels it', 'open', 'Discard', /server cancelled this transfer/],
    ['Discard finds it posted', 'posted', 'Discard', /already posted/],
  ])('resolves the transfer and clears the form when %s', async (_name, serverState, action, message) => {
    const record = await seedPending();
    if (serverState === 'posted') store(record.body);
    if (serverState === 'cancelled') cancelled.add(record.body.client_uuid);
    await openCard();
    await press(action);
    if (action === 'Discard') await press('Confirm');
    expect(await screen.findByText(message)).toBeOnTheScreen();
    expect(savedKeys()).toHaveLength(0);
    expect(postings()).toHaveLength(0);
    await expectClearedForm();
  });

  it.each([
    ['Check status', async () => { await press('Check status'); }],
    ['Discard', async () => { await press('Discard'); await press('Confirm'); }],
    ['Send again', async () => { await press('Send again'); await press('Confirm'); }],
  ])('clears values typed on this screen once %s resolves a lost transfer', async (name, resolve) => {
    await openForm();
    next((call) => {
      // For the status check the server did post; only its answer was lost.
      if (name === 'Check status') store(call.body!);
      return lost();
    });
    await submit();
    await screen.findByText('Unconfirmed transfer');
    await resolve();
    await waitFor(() => expect(savedKeys()).toHaveLength(0));
    await expectClearedForm();
  });

  it('blocks new transfers on an unreadable record until the user removes it', async () => {
    await seedPending();
    mockValues.set(savedKeys()[0], '{broken');
    await open();
    expect(await screen.findByText(/saved transfer cannot be read/)).toBeOnTheScreen();
    noForm();
    await press('Remove saved record');
    await press('Cancel');
    expect(savedKeys()).toHaveLength(1);
    await press('Remove saved record');
    await press('Confirm');
    await waitFor(() => expect(savedKeys()).toHaveLength(0));
    await expectClearedForm();
    expect(calls).toHaveLength(0);
  });
});

describe('server answers on the screen', () => {
  it.each(['first send', 'resend'])('keeps the transfer through a 401 on %s and offers it again after sign-in', async (attempt) => {
    const unauthenticated = () => ({ status: 401, body: { message: 'Unauthenticated.' } });
    let first: Awaited<ReturnType<typeof open>>;
    if (attempt === 'resend') {
      await seedPending();
      first = await openCard();
      next(unauthenticated);
      await press('Send again');
      await press('Confirm');
    } else {
      first = await openForm();
      next(unauthenticated);
      await submit();
    }
    // The real session store ends the session; the saved transfer stays.
    await waitFor(() => expect(useSessionStore.getState().destination).toBe('expired'));
    expect(savedKeys()).toHaveLength(1);
    const uuid = savedRecord().body.client_uuid;
    expect(postings()).toHaveLength(1);
    await first.unmount();

    signIn();
    await openCard();
    expect(postings()).toHaveLength(1);
    await press('Send again');
    await press('Confirm');
    await waitFor(() => expect(mockRouter.back).toHaveBeenCalled());
    expect(postings().map((call) => call.key)).toEqual([uuid, uuid]);
  });

  it('honours Retry-After on a 429: shows the wait, sends nothing until it passes, then resends the same key', async () => {
    const clock = freezeClocks();
    await openForm();
    next(() => refused(429, 'rate_limited', 'Too Many Attempts.', { 'Retry-After': '90' }));
    await submit();
    expect(await screen.findByText(/Try again in 90 seconds/)).toBeOnTheScreen();
    expect(screen.getByText('Unconfirmed transfer')).toBeOnTheScreen();

    clock.set(30_000);
    for (const action of ['Send again', 'Discard', 'Check status']) {
      await press(action);
      if (action !== 'Check status') await press('Confirm');
      expect(await screen.findByText(/Try again in 60 seconds/)).toBeOnTheScreen();
    }
    expect(calls).toHaveLength(1);

    clock.set(91_000);
    expect(calls).toHaveLength(1);
    await press('Send again');
    await press('Confirm');
    await waitFor(() => expect(mockRouter.back).toHaveBeenCalled());
    expect(postings().map((call) => call.key)).toEqual([postings()[0].key, postings()[0].key]);
  });

  it('holds a two-hour Retry-After for the whole two hours, across a restart', async () => {
    const clock = freezeClocks();
    const first = await openForm();
    next(() => refused(429, 'rate_limited', 'Too Many Attempts.', { 'Retry-After': '7200' }));
    await submit();
    expect(await screen.findByText(/Try again in 7200 seconds/)).toBeOnTheScreen();

    await first.unmount();
    clock.set(3_601_000);
    await openCard();
    for (const action of ['Send again', 'Discard', 'Check status']) {
      await press(action);
      if (action !== 'Check status') await press('Confirm');
      expect(await screen.findByText(/Try again in 3599 seconds/)).toBeOnTheScreen();
    }
    expect(calls).toHaveLength(1);

    clock.set(7_200_000);
    await press('Send again');
    await press('Confirm');
    await waitFor(() => expect(mockRouter.back).toHaveBeenCalled());
    expect(postings()).toHaveLength(2);
  });

  it.each([
    ['an unknown 409', () => refused(409, 'duplicate_request', 'Duplicate request.'), 1],
    ['a 409 the status check does not confirm', () => refused(409, 'idempotency_conflict', 'Key reused.'), 2],
    ['an unconfirmed transfer_cancelled', () => refused(409, 'transfer_cancelled'), 2],
    ['a locked period', () => refused(422, 'period_locked', 'Period is locked.'), 1],
    ['a server error', () => refused(500, 'server'), 1],
    ['an HTML page with status 200', () => ({ status: 200, body: '<html>sign in</html>' }), 1],
    ['a success without the transfer', () => ok({}, 201), 1],
  ])('keeps the card after %s', async (_name, answer, requests) => {
    await openForm();
    next(answer);
    await submit();
    expect(await screen.findByText(/transfer is not confirmed/)).toBeOnTheScreen();
    expect(screen.getByText('Unconfirmed transfer')).toBeOnTheScreen();
    expect(savedKeys()).toHaveLength(1);
    expect(calls).toHaveLength(requests);
    expect(postings()).toHaveLength(1);
  });

  it('reconciles a 409 to the posted transfer', async () => {
    await openForm();
    next((call) => {
      store(call.body!);
      return refused(409, 'idempotency_conflict', 'Key reused.');
    });
    await submit();
    await waitFor(() => expect(mockRouter.back).toHaveBeenCalled());
    expect(calls.map((call) => call.method)).toEqual(['POST', 'GET']);
    expect(savedKeys()).toHaveLength(0);
  });

  it('reports a confirmed cancellation met on resend and clears the form', async () => {
    const record = await seedPending();
    cancelled.add(record.body.client_uuid);
    await openCard();
    await press('Send again');
    await press('Confirm');
    expect(await screen.findByText(/server cancelled this transfer/)).toBeOnTheScreen();
    expect(mockRouter.back).not.toHaveBeenCalled();
    expect(calls.map((call) => call.method)).toEqual(['POST', 'GET']);
    await expectClearedForm();
  });

  it('shows the cancellation, not success, if a first send is refused as cancelled', async () => {
    await openForm();
    next((call) => {
      cancelled.add(call.body!.client_uuid);
      return refused(409, 'transfer_cancelled');
    });
    await submit();
    expect(await screen.findByText(/server cancelled this transfer/)).toBeOnTheScreen();
    expect(mockRouter.back).not.toHaveBeenCalled();
    await expectClearedForm();
  });
});

describe('no automatic posting', () => {
  it.each([
    ['a lost connection', lost],
    ['a 429', () => refused(429, 'rate_limited', 'Slow down.', { 'Retry-After': '1' })],
    ['a 500', () => refused(500, 'server')],
    ['a 503', () => refused(503, 'server', 'Maintenance.', { 'Retry-After': '1' })],
  ])('does not post again after %s, whatever happens next', async (_name, answer) => {
    const clock = freezeClocks();
    const first = await openForm();
    next(answer);
    await submit();
    await screen.findByText('Unconfirmed transfer');

    clock.set(3_600_000);
    await setOnline(false);
    await setOnline(true);
    await act(() => new Promise<void>((resolve) => setTimeout(resolve, 1500)));
    await first.unmount();
    transitionIdentity({ userId: 7, companyId: 3 });
    signIn();
    await openCard();

    expect(calls).toHaveLength(1);
  });
});
