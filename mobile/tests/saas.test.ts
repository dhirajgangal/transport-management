import { classifyHttpError } from '@/api/errors';
import { daysLeft } from '@/features/subscription/SubscriptionScreen';
import { resources } from '@/i18n/resources';

describe('subscription and support', () => {
  it('counts whole days left and never goes below zero', () => {
    const now = Date.parse('2026-12-03T00:00:00Z');
    expect(daysLeft('2026-12-04T01:00:00Z', now)).toBe(2);
    expect(daysLeft('2026-12-01T00:00:00Z', now)).toBe(0);
    expect(daysLeft(null, now)).toBeNull();
  });

  it('explains a plan limit in plain words instead of the server text', () => {
    const error = classifyHttpError({ status: 422, body: { error: { code: 'subscription_quota_exceeded', message: 'Quota exceeded.' } } });
    expect(error.kind).toBe('subscription');
    expect(error.message).toContain('plan limit');
  });

  it('has the same words in all three languages', () => {
    const keys = (value: object, prefix = ''): string[] => Object.entries(value).flatMap(([key, item]) => (typeof item === 'object' ? keys(item as object, `${prefix}${key}.`) : [`${prefix}${key}`])).sort();
    const words = resources as unknown as Record<string, { translation?: { saas: object }; saas: object }>;
    const of = (locale: string) => keys((words[locale].translation ?? words[locale]).saas);
    expect(of('hi')).toEqual(of('en'));
    expect(of('gu')).toEqual(of('en'));
  });
});
