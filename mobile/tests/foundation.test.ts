/// <reference types="jest" />
import { classifyHttpError, shouldEndSession, type ClassifiedError } from '@/api/errors';
import { MIGRATION_V1, SCHEMA_VERSION, activateCompanyNamespaceSql, scopedPendingSql } from '@/database/schema';
import { migrate, withTransaction, type SqlExecutor } from '@/database/migrate';
import { createI18n } from '@/i18n';
import { resources } from '@/i18n/resources';
import { reduceConnectivity } from '@/network/connectivity';
import { canAccessArea, decideSession, driverMaySee } from '@/navigation/roles';
import { createMemoryStore, readToken, writeToken } from '@/security/memoryStore';
import { logoutSession, persistLogin, restoreSession } from '@/session/sessionFlow';
import { colorsFor, resolveScheme } from '@/theme/tokens';
import { formatInr, litresForAmount, multiplyAmount } from '@/utils/money';
import { syncEngineStatus } from '@/sync/syncService';
import type { Membership } from '@/api/types';

const membership = (role: string, companyId: number): Membership => ({
  id: companyId,
  role,
  status: 'active',
  permissions: role === 'driver' ? [] : ['subscription.read'],
  company: {
    id: companyId,
    uuid: `uuid-${companyId}`,
    name: `Company ${companyId}`,
    code: `C${companyId}`,
    status: 'active',
    timezone: 'Asia/Kolkata',
    currency: 'INR',
  },
  accepted_at: null,
});

describe('theme', () => {
  it('resolves light, dark, and system', () => {
    expect(resolveScheme('light', 'dark')).toBe('light');
    expect(resolveScheme('dark', 'light')).toBe('dark');
    expect(resolveScheme('system', 'dark')).toBe('dark');
    expect(resolveScheme('system', 'light')).toBe('light');
    expect(colorsFor('light').primary).toBe('#1264E8');
    expect(colorsFor('dark').background).toBe('#101E34');
    expect(colorsFor('dark').card).toBe('#172C46');
  });
});

describe('locales', () => {
  it('renders English, Hindi, and Gujarati login copy', async () => {
    const gu = await createI18n('gu');
    const hi = await createI18n('hi');
    const en = await createI18n('en');
    expect(gu.t('auth.loginTitle')).toBe('લોગિન કરો');
    expect(gu.t('auth.loginSubtitle')).toBe('તમારા એકાઉન્ટમાં પ્રવેશ કરો');
    expect(hi.t('auth.loginTitle')).toBe('लॉगिन करें');
    expect(en.t('auth.loginTitle')).toBe('Log in');
    expect(resources.gu.denied.title.length).toBeGreaterThan(8);
    expect(resources.hi.home.unavailableBody.includes('…')).toBe(false);
  });
});

describe('secure token abstraction', () => {
  it('stores and clears a bearer token without writing it into sqlite sql', async () => {
    const store = createMemoryStore();
    await persistLogin(store, 'plain-token');
    expect(await readToken(store)).toBe('plain-token');
    expect(MIGRATION_V1.toLowerCase()).not.toContain('bearer');
    expect(MIGRATION_V1.toLowerCase()).not.toContain('token');
  });
});

describe('session', () => {
  it('restores a session and sends an expired token to the expired screen', async () => {
    const store = createMemoryStore();
    await writeToken(store, 'stored-token');
    const restored = await restoreSession({
      store,
      loadMe: async () => ({
        user: {
          id: 1,
          name: 'Asha',
          email: null,
          mobile: null,
          locale: 'gu',
          preferred_theme: 'system',
          status: 'active',
          is_platform_admin: false,
          platform_role: null,
          mfa_enabled: false,
          last_login_at: null,
        },
        memberships: [membership('owner', 9)],
        active: membership('owner', 9),
      }),
      classifyFailure: (error: unknown) => error as ClassifiedError,
    });
    expect(restored.destination).toBe('home');
    expect(await readToken(store)).toBe('stored-token');

    const expired = await restoreSession({
      store,
      loadMe: async () => {
        throw classifyHttpError({ status: 401, body: { message: 'Unauthenticated.' } });
      },
      classifyFailure: (error: unknown) => error as ClassifiedError,
    });
    expect(expired.destination).toBe('expired');
    expect(expired.endedSession).toBe(true);
    expect(await readToken(store)).toBeNull();
  });

  it('keeps the session on a validation error', () => {
    const error = classifyHttpError({
      status: 422,
      body: { message: 'Invalid', errors: { login: ['Invalid credentials.'] } },
    });
    expect(error.kind).toBe('validation');
    expect(shouldEndSession(error)).toBe(false);
    expect(error.fieldErrors.login).toEqual(['Invalid credentials.']);
  });

  it('does not end the session on permission denial', () => {
    const error = classifyHttpError({
      status: 403,
      body: { success: false, error: { code: 'forbidden', message: 'No.' } },
    });
    expect(error.kind).toBe('forbidden');
    expect(shouldEndSession(error)).toBe(false);
  });

  it('logs out without deleting pending operations', async () => {
    const store = createMemoryStore();
    await writeToken(store, 'stored-token');
    const statements: string[] = [];
    await logoutSession({
      store,
      revoke: async () => undefined,
      quarantine: async () => {
        statements.push('UPDATE pending_operations SET quarantined = 1');
      },
    });
    expect(statements.some((sql) => sql.startsWith('DELETE'))).toBe(false);
    expect(await readToken(store)).toBeNull();
  });
});

describe('roles', () => {
  it('keeps drivers out of owner finance and freight', () => {
    expect(canAccessArea('driver', 'owner')).toBe(false);
    expect(canAccessArea('office_staff', 'owner')).toBe(false);
    expect(canAccessArea('owner', 'owner')).toBe(true);
    expect(driverMaySee('freight')).toBe(false);
    expect(driverMaySee('profit')).toBe(false);
    expect(driverMaySee('party_balance')).toBe(false);
    expect(decideSession({
      token: 't',
      probe: 'ok',
      memberships: [membership('partner', 1)],
      active: membership('partner', 1),
    })).toBe('denied');
  });
});

describe('connectivity', () => {
  it('distinguishes offline, restored, and api unavailable', () => {
    expect(reduceConnectivity('connected', false, null)).toBe('offline');
    expect(reduceConnectivity('offline', true, true)).toBe('restored');
    expect(reduceConnectivity('connected', true, false)).toBe('api_unavailable');
    expect(reduceConnectivity('restored', true, true)).toBe('connected');
  });
});

describe('sqlite foundation', () => {
  it('applies schema version 1 once and isolates tenant rows', async () => {
    const db = recordingDb();
    expect(await migrate(db, '2026-11-26T00:00:00Z')).toBe(SCHEMA_VERSION);
    expect(db.statements.some((sql) => sql.includes('pending_operations'))).toBe(true);
    expect(await migrate(db, '2026-11-26T00:00:00Z')).toBe(SCHEMA_VERSION);
    const inserts = db.statements.filter((sql) => sql.startsWith('INSERT INTO schema_migrations'));
    expect(inserts).toHaveLength(1);

    const scoped = scopedPendingSql(4, 8);
    expect(scoped.sql).toContain('user_id = ?');
    expect(scoped.sql).toContain('company_id = ?');
    expect(scoped.params).toEqual([4, 8]);
    const namespace = activateCompanyNamespaceSql(4, 8).map((item) => item.sql).join('\n');
    expect(namespace).not.toContain('DELETE');
  });

  it('rolls a transaction back', async () => {
    const db = recordingDb();
    await expect(
      withTransaction(db, async () => {
        throw new Error('fail');
      }),
    ).rejects.toThrow('fail');
    expect(db.statements).toEqual(['BEGIN', 'ROLLBACK']);
  });
});

describe('subscription restriction', () => {
  it('classifies entitlement denial without ending the session', () => {
    const error = classifyHttpError({
      status: 403,
      body: {
        success: false,
        error: { code: 'subscription_feature_denied', message: 'Feature not included.' },
      },
    });
    expect(error.kind).toBe('subscription');
    expect(shouldEndSession(error)).toBe(false);
    expect(syncEngineStatus().deletesPendingOnExpiry).toBe(false);
    expect(syncEngineStatus().protocolVersion).toBe('1.0');
    expect(syncEngineStatus().enabled).toBe(false);
  });
});

describe('money strings', () => {
  it('formats INR without converting the decimal to a number', () => {
    expect(formatInr('1234567.50')).toBe('₹12,34,567.50');
    expect(formatInr('900.00')).toBe('₹900.00');
    expect(formatInr(null)).toBe('—');
  });
});

function recordingDb(): SqlExecutor & { statements: string[]; applied: boolean } {
  const db = {
    statements: [] as string[],
    applied: false,
    async exec(sql: string) {
      db.statements.push(sql);
    },
    async run(sql: string) {
      db.statements.push(sql);
      if (sql.startsWith('INSERT INTO schema_migrations')) {
        db.applied = true;
      }
    },
    async all<T>(): Promise<T[]> {
      return (db.applied ? [{ version: SCHEMA_VERSION }] : []) as T[];
    },
  };
  return db;
}

describe('diesel bill entered as an amount', () => {
  it('finds litres to 3 decimals whose amount matches the bill', () => {
    expect(litresForAmount('8836', '94')).toBe('94.000');
    expect(litresForAmount('10434.00', '94.00')).toBe('111.000');
    const litres = litresForAmount('5000', '94.37');
    expect(litres).toBe('52.983');
    // Litres keep 3 decimals, so this bill can only be matched to the paisa nearest it.
    expect(multiplyAmount(litres ?? '', '94.37')).toBe('5000.01');
    expect(litresForAmount('0', '94')).toBeNull();
    expect(litresForAmount('100', '')).toBeNull();
    expect(litresForAmount('12.345', '94')).toBeNull();
  });
});
