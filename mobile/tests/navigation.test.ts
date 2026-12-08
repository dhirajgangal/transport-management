/// <reference types="jest" />
import { modulesForRole, quickActionsFor, tabLabelKey, tabsForRole } from '@/navigation/shell';

describe('authenticated navigation', () => {
  it('shows each quick action only with the permission its form needs', () => {
    expect(quickActionsFor(['trips.manage', 'diesel.manage', 'expenses.manage', 'ledger.party.manage']).map((item) => item.id))
      .toEqual(['trip', 'diesel', 'expense', 'receipt']);
    expect(quickActionsFor(['trips.read.own', 'diesel.manage.own', 'expenses.manage.own']).map((item) => item.id))
      .toEqual(['diesel', 'expense']);
    expect(quickActionsFor([])).toEqual([]);
  });

  it('names the last tab for what it holds', () => {
    expect(tabLabelKey('more', 'driver')).toBe('nav.profile');
    expect(tabLabelKey('more', 'owner')).toBe('nav.more');
    expect(tabLabelKey('trips', 'driver')).toBe('nav.myTrips');
    expect(tabLabelKey('trips', 'owner')).toBe('nav.trips');
  });

  it('shows owner and staff modules and keeps drivers off financial modules', () => {
    const owner = modulesForRole('owner').map((item) => item.id);
    const staff = modulesForRole('office_staff').map((item) => item.id);
    expect(owner).toEqual(['vehicles', 'drivers', 'trips', 'diesel', 'expenses', 'parties', 'fuel']);
    expect(staff).toEqual(owner);
    expect(modulesForRole('driver').map((item) => item.id)).toEqual(['trips', 'diesel', 'expenses']);
    expect(tabsForRole('driver')).not.toContain('accounts');
    expect(tabsForRole('office_staff', ['trips.read'])).not.toContain('accounts');
    expect(tabsForRole('office_staff', ['accounting.read'])).toContain('accounts');
    expect(tabsForRole('owner')).toEqual(['home', 'vehicles', 'trips', 'accounts', 'more']);
  });
});
