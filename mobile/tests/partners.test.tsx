import { stagesComplete, stagesPayload, type Stage } from '@/features/partners/DistributionScreens';
import { resources } from '@/i18n/resources';

const stage = (over: Partial<Stage> = {}): Stage => ({ name: 'Shares', basis: 'remaining_result', method: 'percentage', members: [{ partnerId: '4', percent: '33.333333' }], ...over });

describe('profit-sharing stages', () => {
  it('sends percentages as typed text and none for an equal split', () => {
    expect(stagesPayload([stage()])[0].members).toEqual([{ partner_id: 4, sort_order: 1, percentage: '33.333333' }]);
    expect(stagesPayload([stage({ method: 'equal_split' })])[0].members).toEqual([{ partner_id: 4, sort_order: 1 }]);
  });

  it('needs a name, a partner and a percentage unless split equally', () => {
    expect(stagesComplete([stage()])).toBe(true);
    expect(stagesComplete([stage({ name: ' ' })])).toBe(false);
    expect(stagesComplete([stage({ members: [{ partnerId: '4', percent: '' }] })])).toBe(false);
    expect(stagesComplete([stage({ method: 'equal_split', members: [{ partnerId: '4', percent: '' }] })])).toBe(true);
  });

  it('has the same partner and report words in all three languages', () => {
    const keys = (value: object, prefix = ''): string[] => Object.entries(value).flatMap(([key, item]) => (typeof item === 'object' ? keys(item, `${prefix}${key}.`) : [`${prefix}${key}`])).sort();
    const words = resources as unknown as Record<string, { translation?: Record<string, object> } & Record<string, object>>;
    const of = (locale: string, space: string) => keys((words[locale].translation ?? words[locale])[space as 'pt']);
    for (const space of ['pt', 'rep']) {
      expect(of('hi', space)).toEqual(of('en', space));
      expect(of('gu', space)).toEqual(of('en', space));
    }
  });
});
