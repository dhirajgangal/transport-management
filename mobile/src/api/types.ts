export type TenantRole = 'owner' | 'office_staff' | 'driver';

export type AuthUser = {
  id: number;
  name: string;
  email: string | null;
  mobile: string | null;
  locale: string;
  preferred_theme: string;
  status: string;
  is_platform_admin: boolean;
  platform_role: string | null;
  mfa_enabled: boolean;
  last_login_at: string | null;
};

export type CompanySummary = {
  id: number;
  uuid: string;
  name: string;
  code: string;
  status: string;
  timezone: string;
  currency: string;
};

export type Membership = {
  id: number;
  role: string;
  status: string;
  permissions: string[];
  company: CompanySummary;
  accepted_at: string | null;
};

export type DeviceSummary = {
  id: number;
  name: string;
  device_uuid: string | null;
  device_name: string | null;
  platform: string | null;
  last_used_at: string | null;
  created_at: string | null;
};

/** Login 200 body is not declared in OpenAPI. These fields match MobileAuthController. */
export type MobileLoginData = {
  token: string;
  token_type: string;
  user: AuthUser;
  memberships: Membership[];
  device: DeviceSummary;
  pin_session?: boolean;
  has_pin?: boolean;
  /** An owner still on a password, who is asked to set a PIN. */
  pin_setup_required?: boolean;
  pin_temporary?: boolean;
};

export type MeData = {
  user: AuthUser;
  memberships: Membership[];
  active_membership: Membership | null;
  /** True after a mobile number and PIN sign-in, which has no password to change. */
  pin_session?: boolean;
  has_pin?: boolean;
  pin_setup_required?: boolean;
  pin_temporary?: boolean;
};

export type PinCompany = { id: number; name: string | null; role: string };

export type SubscriptionRead = {
  id: number;
  uuid: string;
  status: string;
  plan_id: number;
  plan_version_id: number;
  billing_interval: string | null;
  currency: string;
  price_snapshot: string | null;
  trial_ends_at: string | null;
  current_period_end: string | null;
  access_type?: string;
};

export type SubscriptionCurrentData = {
  subscription: SubscriptionRead | null;
};
