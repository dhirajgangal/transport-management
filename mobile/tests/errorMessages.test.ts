import { classifyHttpError } from '@/api/errors';
import i18n from '@/i18n';

const login = { status: 422, body: { message: 'Invalid', errors: { login: ['Invalid credentials.'] }, error: { code: 'validation_error', message: 'Invalid credentials.' } } };

afterAll(async () => {
  await i18n.changeLanguage('en');
});

describe('error wording', () => {
  it.each(['hi', 'gu'])('never shows English server text in %s', async (locale) => {
    await i18n.changeLanguage(locale);
    const refused = classifyHttpError(login);
    expect(refused.fieldErrors.login).toEqual([i18n.t('auth.invalid')]);
    expect(refused.message).toBe(i18n.t('apiError.validation'));
    expect(classifyHttpError({ status: 409, body: { error: { code: 'trip_not_active', message: 'Trip is not active.' } } }).message).toBe(i18n.t('apiError.tripNotActive'));
    expect(classifyHttpError({ status: 418, body: { error: { code: 'something_new', message: 'New refusal.' } } }).message).toBe(i18n.t('apiError.unknown'));
    expect(classifyHttpError({ status: null, body: null, networkFailure: true, deviceOnline: false }).message).toBe(i18n.t('apiError.offline'));
    expect(i18n.t('apiError.unknown')).not.toMatch(/[a-z]{3}/i);
  });

  it('keeps a refusal written for people in English', async () => {
    await i18n.changeLanguage('en');
    expect(classifyHttpError({ status: 403, body: { error: { code: 'forbidden', message: 'Not allowed.' } } }).message).toBe('Not allowed.');
  });

  it.each([
    [500, 'SQLSTATE[HY000]: General error'],
    [500, 'Server Error'],
    [404, 'No query results for model [App\\Models\\Trip] 9'],
    [400, 'ErrorException in /var/www/app/Http/Foo.php:12'],
  ])('hides technical text from a %s response', async (status, message) => {
    await i18n.changeLanguage('en');
    const shown = classifyHttpError({ status, body: { message } }).message;
    expect(shown).not.toContain(message);
    expect(shown).not.toMatch(/SQLSTATE|\.php|Models/);
  });
});
