import { classifyHttpError } from '@/api/errors';
import i18n from '@/i18n';
import { problemText } from '@/features/shared/problem';
import { isAmount, typedNumber } from '@/utils/typedNumber';

/** UAT-020: a refused trip says which field and why, in the reader's language. */
describe('trip validation', () => {
  afterAll(() => i18n.changeLanguage('en'));

  it('reads amounts the way people type them and leaves unclear ones to be refused', () => {
    for (const typed of ['23100', '23,100', '₹ 23,100', '૨૩૧૦૦', '२३१००', '23100.']) expect(typedNumber(typed)).toBe('23100');
    expect(typedNumber('1,23,456.50')).toBe('123456.50');
    expect(typedNumber('1,234,567')).toBe('1234567');
    for (const unclear of ['12,5', '23,10', 'abc', '1,2,3']) {
      expect(typedNumber(unclear)).toBe(unclear);
      expect(isAmount(unclear)).toBe(false);
    }
  });

  const refusal = (code: string, field: string, message: string) => classifyHttpError({
    status: 422, body: { success: false, error: { code, message, details: { [field]: [message] } } },
  });

  it.each(['en', 'hi', 'gu'])('names the field and the reason in %s, never only "check the details"', async (language) => {
    await i18n.changeLanguage(language);
    const labels = { driver_id: i18n.t('ops.driver') };
    const failure = refusal('driver_not_linked', 'driver_id', 'This driver is not linked to this vehicle. Link them first.');
    const text = problemText(failure, labels);
    expect(text).toBe(`${i18n.t('ops.driver')}: ${i18n.t('apiError.driverNotLinked')}`);
    expect(text).not.toContain(i18n.t('apiError.validation'));
  });

  it('words a badly formed number plainly and drops the line once the field is changed', async () => {
    await i18n.changeLanguage('gu');
    const failure = classifyHttpError({ status: 422, body: { message: 'x', errors: { freight_amount: ['The freight amount field format is invalid.'] } } });
    expect(failure.fieldErrors.freight_amount).toEqual([i18n.t('apiError.fieldNumber')]);
    expect(problemText(failure, { freight_amount: 'ભાડું' }, () => undefined)).toBe('');
  });

  it('keeps network and server failures as themselves', () => {
    const offline = classifyHttpError({ status: null, body: null, networkFailure: true });
    const server = classifyHttpError({ status: 500, body: {} });
    expect(problemText(offline, {})).toBe(offline.message);
    expect(problemText(server, {})).toBe(server.message);
    expect(offline.message).not.toBe(server.message);
  });
});
