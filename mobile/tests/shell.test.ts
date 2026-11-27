/// <reference types="jest" />
import { modulesForRole, tabsForRole } from '@/navigation/shell';

describe('owner shell', () => {
  it('gives the owner the reference tabs and business modules', () => {
    expect(tabsForRole('owner')).toEqual(['home', 'vehicles', 'trips', 'accounts', 'more']);
    expect(modulesForRole('owner').map((item) => item.id)).toEqual([
      'vehicles',
      'drivers',
      'trips',
      'diesel',
      'expenses',
      'parties',
      'fuel',
    ]);
  });

  it('keeps parties and accounts off the driver shell', () => {
    expect(tabsForRole('driver')).not.toContain('accounts');
    expect(modulesForRole('driver').map((item) => item.id)).not.toContain('parties');
  });
});
