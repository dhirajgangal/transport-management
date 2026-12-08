import type { KitIconName } from '@/components/KitIcon';

import { asRecord } from '@/features/masters/contract';

export type FieldWhen = 'always' | 'create' | 'edit';

export type FieldDef = {
  key: string;
  labelKey: string;
  required?: boolean;
  when?: FieldWhen;
  restricted?: boolean;
  /** The column cannot be empty on the server, so an edit may change it but not clear it. */
  keep?: boolean;
  decimal?: boolean;
  options?: { value: string; labelKey: string }[];
  optionsFrom?: 'vehicle_types' | 'drivers' | 'locations' | 'partners';
  /** Shown only while another field holds this value. */
  showWhen?: { key: string; value: string };
};

export type MasterDefinition = {
  kind: string;
  icon: KitIconName;
  titleKey: string;
  subtitleKey: string;
  addKey: string;
  formTitleKey: string;
  collection: string;
  itemKey: string;
  listPath: string;
  resourcePath: string;
  hasShow: boolean;
  hasRestore: boolean;
  statusField: string;
  filterParam?: string;
  /** False when the list endpoint has no search. */
  searchable?: boolean;
  filters: { value: string; labelKey: string }[];
  fields: FieldDef[];
  /** A long form is split into these; fields keep their order inside each step. */
  steps?: { titleKey: string; keys: string[] }[];
  /** A short form keeps these optional fields folded under "More details" instead of using steps. */
  more?: string[];
  title: (row: Record<string, unknown>) => string;
  subtitle: (row: Record<string, unknown>) => string;
};

const statusFilters = [
  { value: '', labelKey: 'masters.all' },
  { value: 'active', labelKey: 'masters.active' },
  { value: 'inactive', labelKey: 'masters.inactive' },
];

/** Only people who may manage masters can list archived records. */
const archivedFilter = { value: 'archived', labelKey: 'masters.archived' };

const statusOptions = [
  { value: 'active', labelKey: 'masters.active' },
  { value: 'inactive', labelKey: 'masters.inactive' },
];

function text(row: Record<string, unknown>, key: string): string {
  const value = row[key];
  return typeof value === 'string' ? value : '';
}

function nested(row: Record<string, unknown>, key: string, field: string): string {
  const value = asRecord(row[key]);
  const inner = value?.[field];
  return typeof inner === 'string' ? inner : '';
}

export const vehicleMaster: MasterDefinition = {
  kind: 'vehicles',
  icon: 'vehicles',
  titleKey: 'masters.vehiclesTitle',
  subtitleKey: 'masters.vehiclesSubtitle',
  addKey: 'masters.newVehicle',
  formTitleKey: 'masters.addVehicle',
  collection: 'vehicles',
  itemKey: 'vehicle',
  listPath: '/vehicles',
  resourcePath: '/vehicles',
  hasShow: true,
  hasRestore: true,
  statusField: 'status',
  filterParam: 'status',
  filters: [...statusFilters, archivedFilter],
  title: (row) => text(row, 'registration_number'),
  subtitle: (row) => [nested(row, 'vehicle_type', 'name'), nested(row, 'assigned_driver', 'name')].filter(Boolean).join(' • '),
  steps: [
    { titleKey: 'steps.basic', keys: ['registration_number', 'ownership_type', 'vehicle_type_id', 'rented_owner_name', 'rented_owner_mobile', 'rented_owner_address'] },
    { titleKey: 'steps.details', keys: ['model', 'opening_odometer', 'assign_driver_id', 'brand', 'manufacturing_year', 'loading_capacity', 'capacity_unit', 'fuel_type'] },
    { titleKey: 'steps.documents', keys: ['insurance_provider', 'insurance_policy_number', 'insurance_expires_on', 'fitness_certificate_number', 'fitness_expires_on', 'permit_number', 'permit_expires_on', 'puc_number', 'puc_expires_on', 'notes', 'status'] },
  ],
  fields: [
    { key: 'registration_number', labelKey: 'masters.registration', required: true },
    { key: 'ownership_type', labelKey: 'masters.ownership', required: true, options: [
      { value: 'owned', labelKey: 'masters.owned' },
      { value: 'rented', labelKey: 'masters.rented' },
    ] },
    { key: 'vehicle_type_id', labelKey: 'masters.vehicleType', optionsFrom: 'vehicle_types' },
    { key: 'model', labelKey: 'masters.model' },
    { key: 'opening_odometer', labelKey: 'masters.odometerField', decimal: true, when: 'create' },
    { key: 'assign_driver_id', labelKey: 'masters.assign', optionsFrom: 'drivers', when: 'create' },
    { key: 'brand', labelKey: 'masters.brand', when: 'edit' },
    { key: 'manufacturing_year', labelKey: 'masters.year', when: 'edit' },
    { key: 'loading_capacity', labelKey: 'masters.capacity', decimal: true, when: 'edit' },
    { key: 'capacity_unit', labelKey: 'masters.unit', when: 'edit' },
    { key: 'fuel_type', labelKey: 'masters.fuelType', when: 'edit' },
    { key: 'rented_owner_name', labelKey: 'masters.rentedOwnerName', showWhen: { key: 'ownership_type', value: 'rented' } },
    { key: 'rented_owner_mobile', labelKey: 'masters.rentedOwnerMobile', showWhen: { key: 'ownership_type', value: 'rented' } },
    { key: 'rented_owner_address', labelKey: 'masters.rentedOwnerAddress', showWhen: { key: 'ownership_type', value: 'rented' } },
    { key: 'insurance_provider', labelKey: 'masters.insuranceProvider' },
    { key: 'insurance_policy_number', labelKey: 'masters.policyNumber' },
    { key: 'insurance_expires_on', labelKey: 'masters.insurance' },
    { key: 'fitness_certificate_number', labelKey: 'masters.fitnessNumber' },
    { key: 'fitness_expires_on', labelKey: 'masters.fitness' },
    { key: 'permit_number', labelKey: 'masters.permitNumber' },
    { key: 'permit_expires_on', labelKey: 'masters.permit' },
    { key: 'puc_number', labelKey: 'masters.pucNumber' },
    { key: 'puc_expires_on', labelKey: 'masters.puc' },
    { key: 'notes', labelKey: 'masters.notes', when: 'edit' },
    { key: 'status', labelKey: 'masters.active', when: 'edit', options: statusOptions },
  ],
};

export const driverMaster: MasterDefinition = {
  kind: 'drivers',
  icon: 'driver',
  titleKey: 'masters.driversTitle',
  subtitleKey: 'masters.driversSubtitle',
  addKey: 'masters.newDriver',
  formTitleKey: 'masters.newDriver',
  collection: 'drivers',
  itemKey: 'driver',
  listPath: '/drivers',
  resourcePath: '/drivers',
  hasShow: true,
  hasRestore: true,
  statusField: 'employment_status',
  filterParam: 'employment_status',
  filters: [
    { value: '', labelKey: 'masters.all' },
    { value: 'active', labelKey: 'masters.active' },
    { value: 'on_leave', labelKey: 'masters.onLeave' },
    archivedFilter,
  ],
  title: (row) => text(row, 'name'),
  subtitle: (row) => [text(row, 'mobile'), nested(row, 'assigned_vehicle', 'registration_number')].filter(Boolean).join(' • '),
  steps: [
    { titleKey: 'steps.basic', keys: ['name', 'mobile'] },
    { titleKey: 'steps.pay', keys: ['compensation_type', 'salary_type', 'salary_amount'] },
    { titleKey: 'steps.licence', keys: ['licence_number', 'licence_type', 'licence_issued_on', 'licence_expires_on', 'joined_on', 'emergency_contact_name', 'emergency_contact_mobile', 'address', 'employment_status', 'notes'] },
  ],
  fields: [
    { key: 'name', labelKey: 'masters.name', required: true },
    { key: 'mobile', labelKey: 'masters.mobile', required: true },
    { key: 'compensation_type', labelKey: 'masters.compensation', options: [
      { value: 'salaried_driver', labelKey: 'masters.salaried' },
      { value: 'daily_rate_driver', labelKey: 'masters.dailyRate' },
    ] },
    { key: 'salary_type', labelKey: 'masters.salaryType', restricted: true, options: [
      { value: 'monthly', labelKey: 'masters.monthly' },
      { value: 'trip', labelKey: 'masters.tripPay' },
      { value: 'fixed', labelKey: 'masters.fixed' },
      { value: 'none', labelKey: 'masters.nonePay' },
    ] },
    { key: 'salary_amount', labelKey: 'masters.salaryAmount', decimal: true, restricted: true },
    { key: 'licence_number', labelKey: 'masters.licence' },
    { key: 'licence_type', labelKey: 'masters.licenceType' },
    { key: 'licence_issued_on', labelKey: 'masters.licenceIssued' },
    { key: 'licence_expires_on', labelKey: 'masters.licenceExpiry' },
    { key: 'joined_on', labelKey: 'masters.joined' },
    { key: 'emergency_contact_name', labelKey: 'masters.emergencyName' },
    { key: 'emergency_contact_mobile', labelKey: 'masters.emergencyMobile' },
    { key: 'address', labelKey: 'masters.address' },
    { key: 'employment_status', labelKey: 'masters.active', when: 'edit', options: [
      { value: 'active', labelKey: 'masters.active' },
      { value: 'inactive', labelKey: 'masters.inactive' },
      { value: 'on_leave', labelKey: 'masters.onLeave' },
      { value: 'terminated', labelKey: 'masters.ended' },
    ] },
    { key: 'notes', labelKey: 'masters.notes', when: 'edit' },
  ],
};

export const partyMaster: MasterDefinition = {
  kind: 'parties',
  icon: 'party-ledger',
  titleKey: 'masters.partiesTitle',
  subtitleKey: 'masters.partiesSubtitle',
  addKey: 'masters.newParty',
  formTitleKey: 'masters.newParty',
  collection: 'parties',
  itemKey: 'party',
  listPath: '/parties',
  resourcePath: '/parties',
  hasShow: true,
  hasRestore: true,
  statusField: 'status',
  filterParam: 'status',
  filters: [...statusFilters, archivedFilter],
  title: (row) => text(row, 'name'),
  subtitle: (row) => text(row, 'city') || text(row, 'mobile'),
  steps: [
    { titleKey: 'steps.nameContact', keys: ['name', 'contact_person', 'mobile', 'email'] },
    { titleKey: 'steps.addressGst', keys: ['billing_address', 'city', 'state', 'pin_code', 'gstin'] },
    { titleKey: 'steps.money', keys: ['credit_limit', 'opening_balance', 'opening_balance_type', 'opening_balance_date', 'payment_terms_days', 'notes', 'status'] },
  ],
  fields: [
    { key: 'name', labelKey: 'masters.name', required: true },
    { key: 'contact_person', labelKey: 'masters.contact' },
    { key: 'mobile', labelKey: 'masters.mobile' },
    { key: 'email', labelKey: 'masters.email' },
    { key: 'city', labelKey: 'masters.city' },
    { key: 'state', labelKey: 'masters.state' },
    { key: 'pin_code', labelKey: 'masters.pin' },
    { key: 'gstin', labelKey: 'masters.gstin' },
    { key: 'billing_address', labelKey: 'masters.address' },
    { key: 'credit_limit', labelKey: 'masters.creditLimit', decimal: true, restricted: true },
    { key: 'opening_balance', labelKey: 'masters.openingBalance', decimal: true, restricted: true, keep: true },
    { key: 'opening_balance_type', labelKey: 'masters.balanceType', restricted: true, keep: true, options: [
      { value: 'receivable', labelKey: 'masters.receivable' },
      { value: 'payable', labelKey: 'masters.payableType' },
    ] },
    { key: 'opening_balance_date', labelKey: 'masters.balanceDate', restricted: true },
    { key: 'payment_terms_days', labelKey: 'masters.paymentTerms' },
    { key: 'notes', labelKey: 'masters.notes' },
    { key: 'status', labelKey: 'masters.active', when: 'edit', options: statusOptions },
  ],
};

export const pumpMaster: MasterDefinition = {
  kind: 'fuel-pumps',
  icon: 'pump-ledger',
  titleKey: 'masters.pumpsTitle',
  subtitleKey: 'masters.pumpsSubtitle',
  addKey: 'masters.newPump',
  formTitleKey: 'masters.newPump',
  collection: 'fuel_pumps',
  itemKey: 'fuel_pump',
  listPath: '/fuel-pumps',
  resourcePath: '/fuel-pumps',
  hasShow: true,
  hasRestore: true,
  statusField: 'status',
  filterParam: 'status',
  filters: [...statusFilters, archivedFilter],
  title: (row) => text(row, 'name'),
  subtitle: (row) => text(row, 'city'),
  // One short screen. Diesel prices change often, so the rate is asked on each diesel bill, not here (UAT-013).
  more: ['contact_person', 'address', 'state', 'pin_code', 'location_id', 'credit_limit', 'opening_payable_balance', 'opening_balance_date', 'payment_terms_days', 'notes'],
  fields: [
    { key: 'name', labelKey: 'masters.name', required: true },
    { key: 'city', labelKey: 'masters.villageCity' },
    { key: 'mobile', labelKey: 'masters.mobile' },
    { key: 'contact_person', labelKey: 'masters.contact' },
    { key: 'address', labelKey: 'masters.address' },
    { key: 'state', labelKey: 'masters.state' },
    { key: 'pin_code', labelKey: 'masters.pin' },
    { key: 'location_id', labelKey: 'masters.locationsTitle', optionsFrom: 'locations' },
    { key: 'credit_limit', labelKey: 'masters.creditLimit', decimal: true, restricted: true },
    { key: 'opening_payable_balance', labelKey: 'masters.payable', decimal: true, restricted: true, keep: true },
    { key: 'opening_balance_date', labelKey: 'masters.balanceDate', restricted: true },
    { key: 'payment_terms_days', labelKey: 'masters.paymentTerms', restricted: true },
    { key: 'notes', labelKey: 'masters.notes' },
    { key: 'status', labelKey: 'masters.active', when: 'edit', options: statusOptions },
  ],
};

export const partnerMaster: MasterDefinition = {
  kind: 'partners',
  icon: 'partner',
  titleKey: 'masters.partnersTitle',
  subtitleKey: 'masters.partnersSubtitle',
  addKey: 'masters.newPartner',
  formTitleKey: 'masters.newPartner',
  collection: 'partners',
  itemKey: 'partner',
  listPath: '/partners',
  resourcePath: '/partners',
  hasShow: true,
  hasRestore: true,
  statusField: 'status',
  filterParam: 'status',
  filters: [...statusFilters, archivedFilter],
  title: (row) => text(row, 'name'),
  subtitle: (row) => text(row, 'partner_type'),
  steps: [
    { titleKey: 'steps.basic', keys: ['name', 'partner_type', 'mobile'] },
    { titleKey: 'steps.more', keys: ['email', 'address', 'joined_on', 'notes', 'status'] },
  ],
  fields: [
    { key: 'name', labelKey: 'masters.name', required: true },
    { key: 'partner_type', labelKey: 'masters.partnerType', options: [
      { value: 'individual', labelKey: 'masters.individual' },
      { value: 'organization', labelKey: 'masters.organization' },
      { value: 'joint', labelKey: 'masters.joint' },
    ] },
    { key: 'mobile', labelKey: 'masters.mobile' },
    { key: 'email', labelKey: 'masters.email' },
    { key: 'address', labelKey: 'masters.address' },
    { key: 'joined_on', labelKey: 'masters.joined' },
    { key: 'notes', labelKey: 'masters.notes' },
    { key: 'status', labelKey: 'masters.active', when: 'edit', options: statusOptions },
  ],
};

export const supportingMasters: Record<string, MasterDefinition> = {
  'vehicle-types': {
    kind: 'vehicle-types',
    icon: 'vehicles',
    titleKey: 'masters.typesTitle',
    subtitleKey: 'masters.typesSubtitle',
    addKey: 'masters.add',
    formTitleKey: 'masters.typesTitle',
    collection: 'vehicle_types',
    itemKey: 'vehicle_type',
    listPath: '/vehicle-types',
    resourcePath: '/vehicle-types',
    hasShow: false,
    hasRestore: true,
    statusField: 'status',
    filterParam: 'status',
    filters: [...statusFilters, archivedFilter],
    title: (row) => text(row, 'name'),
    subtitle: (row) => text(row, 'code'),
    fields: [
      { key: 'name', labelKey: 'masters.name', required: true },
      { key: 'code', labelKey: 'masters.code' },
      { key: 'description', labelKey: 'masters.description' },
      { key: 'status', labelKey: 'masters.active', when: 'edit', options: statusOptions },
    ],
  },
  'expense-categories': {
    kind: 'expense-categories',
    icon: 'expense',
    titleKey: 'masters.categoriesTitle',
    subtitleKey: 'masters.categoriesSubtitle',
    addKey: 'masters.add',
    formTitleKey: 'masters.categoriesTitle',
    collection: 'expense_categories',
    itemKey: 'expense_category',
    listPath: '/expense-categories',
    resourcePath: '/expense-categories',
    hasShow: false,
    hasRestore: true,
    statusField: 'status',
    filterParam: 'status',
    filters: [...statusFilters, archivedFilter],
    title: (row) => text(row, 'name'),
    subtitle: (row) => text(row, 'classification'),
    fields: [
      { key: 'name', labelKey: 'masters.name', required: true },
      { key: 'code', labelKey: 'masters.code', required: true, when: 'create' },
      { key: 'classification', labelKey: 'masters.classification', required: true, options: [
        { value: 'trip', labelKey: 'masters.tripClass' },
        { value: 'vehicle_fixed', labelKey: 'masters.vehicleFixed' },
        { value: 'office', labelKey: 'masters.office' },
        { value: 'other', labelKey: 'masters.other' },
      ] },
      { key: 'status', labelKey: 'masters.active', when: 'edit', options: statusOptions },
    ],
  },
  locations: {
    kind: 'locations',
    icon: 'map',
    titleKey: 'masters.locationsTitle',
    subtitleKey: 'masters.locationsSubtitle',
    addKey: 'masters.add',
    formTitleKey: 'masters.locationsTitle',
    collection: 'locations',
    itemKey: 'location',
    listPath: '/locations',
    resourcePath: '/locations',
    hasShow: false,
    hasRestore: true,
    statusField: 'status',
    filterParam: 'status',
    filters: [...statusFilters, archivedFilter],
    title: (row) => text(row, 'name'),
    subtitle: (row) => text(row, 'city'),
    fields: [
      { key: 'name', labelKey: 'masters.name', required: true },
      { key: 'city', labelKey: 'masters.city' },
      { key: 'state', labelKey: 'masters.state' },
      { key: 'pin_code', labelKey: 'masters.pin' },
      { key: 'latitude', labelKey: 'masters.latitude', decimal: true },
      { key: 'longitude', labelKey: 'masters.longitude', decimal: true },
      { key: 'notes', labelKey: 'masters.notes' },
      { key: 'status', labelKey: 'masters.active', when: 'edit', options: statusOptions },
    ],
  },
  routes: {
    kind: 'routes',
    icon: 'route',
    titleKey: 'masters.routesTitle',
    subtitleKey: 'masters.routesSubtitle',
    addKey: 'masters.add',
    formTitleKey: 'masters.routesTitle',
    collection: 'routes',
    itemKey: 'route',
    listPath: '/routes',
    resourcePath: '/routes',
    hasShow: false,
    hasRestore: true,
    statusField: 'status',
    filterParam: 'status',
    filters: [...statusFilters, archivedFilter],
    title: (row) => text(row, 'name'),
    subtitle: (row) => [nested(row, 'origin', 'name'), nested(row, 'destination', 'name')].filter(Boolean).join(' → '),
    fields: [
      { key: 'name', labelKey: 'masters.name', required: true },
      { key: 'origin_location_id', labelKey: 'masters.origin', required: true, optionsFrom: 'locations' },
      { key: 'destination_location_id', labelKey: 'masters.destination', required: true, optionsFrom: 'locations' },
      { key: 'estimated_distance_km', labelKey: 'masters.distance', decimal: true },
      { key: 'notes', labelKey: 'masters.notes' },
      { key: 'status', labelKey: 'masters.active', when: 'edit', options: statusOptions },
    ],
  },
  materials: {
    kind: 'materials',
    icon: 'trailer',
    titleKey: 'masters.materialsTitle',
    subtitleKey: 'masters.materialsSubtitle',
    addKey: 'masters.add',
    formTitleKey: 'masters.materialsTitle',
    collection: 'materials',
    itemKey: 'material',
    listPath: '/materials',
    resourcePath: '/materials',
    hasShow: false,
    hasRestore: true,
    statusField: 'status',
    filterParam: 'status',
    filters: [...statusFilters, archivedFilter],
    title: (row) => text(row, 'name'),
    subtitle: (row) => text(row, 'unit'),
    fields: [
      { key: 'name', labelKey: 'masters.name', required: true },
      { key: 'unit', labelKey: 'masters.unit', required: true },
      { key: 'description', labelKey: 'masters.description' },
      { key: 'status', labelKey: 'masters.active', when: 'edit', options: statusOptions },
    ],
  },
};

export const vehicleGroupMaster: MasterDefinition = {
  kind: 'vehicle-groups',
  icon: 'vehicles',
  titleKey: 'masters.groupsTitle',
  subtitleKey: 'masters.groupsSubtitle',
  addKey: 'masters.newGroup',
  formTitleKey: 'masters.newGroup',
  collection: 'vehicle_groups',
  itemKey: 'vehicle_group',
  listPath: '/vehicle-groups',
  resourcePath: '/vehicle-groups',
  hasShow: true,
  hasRestore: true,
  statusField: 'status',
  filterParam: 'status',
  searchable: false,
  filters: [{ value: '', labelKey: 'masters.all' }, archivedFilter],
  title: (row) => text(row, 'name'),
  subtitle: (row) => text(row, 'code'),
  fields: [
    { key: 'name', labelKey: 'masters.name', required: true },
    { key: 'code', labelKey: 'masters.code' },
    { key: 'notes', labelKey: 'masters.notes' },
    { key: 'status', labelKey: 'masters.active', when: 'edit', options: statusOptions },
  ],
};

export function masterByKind(kind: string): MasterDefinition | null {
  if (kind === 'vehicles') return vehicleMaster;
  if (kind === 'drivers') return driverMaster;
  if (kind === 'parties') return partyMaster;
  if (kind === 'fuel-pumps') return pumpMaster;
  if (kind === 'partners') return partnerMaster;
  if (kind === 'vehicle-groups') return vehicleGroupMaster;
  return supportingMasters[kind] ?? null;
}

export function visibleFields(definition: MasterDefinition, mode: 'create' | 'edit', role: string): FieldDef[] {
  return definition.fields.filter((field) => {
    if (field.restricted && role === 'driver') {
      return false;
    }
    if (field.when && field.when !== 'always' && field.when !== mode) {
      return false;
    }
    return true;
  });
}
