/// <reference types="jest" />
import { activityLines } from '@/features/activity/describe';
import i18n from '@/i18n';

const row = { id: 1, at: null, actor: null, details: {} };

describe('company activity wording', () => {
  it('names what happened and what changed in each language', async () => {
    await i18n.changeLanguage('en');
    const lines = activityLines(i18n.t, { ...row, action: 'diesel.updated', details: { changes: { amount: ['900.00', '1080.00'], fuel_pump_id: [1, 2] }, reason: 'Wrong bill' } });
    expect(lines.title).toBe('Diesel · changed');
    expect(lines.details).toEqual(['Amount: ₹900.00 → ₹1,080.00', 'Reason: Wrong bill']);
    await i18n.changeLanguage('gu');
    expect(activityLines(i18n.t, { ...row, action: 'membership.owner_added' }).title).toBe('સભ્ય · માલિક ઉમેર્યા');
    await i18n.changeLanguage('hi');
    expect(activityLines(i18n.t, { ...row, action: 'something.never_seen' }).title).toBe('रिकॉर्ड · अपडेट');
    await i18n.changeLanguage('en');
  });
});
