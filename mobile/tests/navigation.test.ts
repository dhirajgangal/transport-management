/// <reference types="jest" />
import { modulesForRole, reachableTabOptions, screensBeyondTabBar, tabsForRole } from '@/navigation/shell';

describe('authenticated navigation', () => {
  it('does not hide module screens from the router', () => {
    expect(screensBeyondTabBar).toEqual([
      'drivers',
      'diesel',
      'expenses',
      'parties',
      'fuel',
      'partners',
      'masters',
      'profile',
      'finance',
    ]);
    expect(reachableTabOptions()).toEqual({});
    expect(Object.prototype.hasOwnProperty.call(reachableTabOptions(), 'href')).toBe(false);
  });

  it('shows owner and staff modules and keeps drivers off financial modules', () => {
    const owner = modulesForRole('owner').map((item) => item.id);
    const staff = modulesForRole('office_staff').map((item) => item.id);
    expect(owner).toEqual(['vehicles', 'drivers', 'trips', 'diesel', 'expenses', 'parties', 'fuel']);
    expect(staff).toEqual(owner);
    expect(modulesForRole('driver').map((item) => item.id)).toEqual(['trips', 'diesel', 'expenses']);
    expect(tabsForRole('driver')).not.toContain('accounts');
    expect(tabsForRole('owner')).toEqual(['home', 'vehicles', 'trips', 'accounts', 'more']);
  });
});
