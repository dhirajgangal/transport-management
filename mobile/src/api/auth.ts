import type { ApiCaller, MobileLoginRequest } from '@/api/client';
import type { MeData, MobileLoginData, PinCompany, SubscriptionCurrentData } from '@/api/types';

export function login(api: ApiCaller, body: MobileLoginRequest) {
  return api.request<MobileLoginData>({
    method: 'POST',
    path: '/auth/mobile/login',
    body,
    allowDuringIdentityTransition: true,
  });
}

export type PinLoginRequest = {
  mobile: string;
  pin: string;
  company_id?: number;
  email_code?: string;
  device_uuid: string;
  device_name: string;
  platform: string;
};

export function pinLogin(api: ApiCaller, body: PinLoginRequest) {
  return api.request<MobileLoginData | { choose_company: PinCompany[] } | { verify_device: { email_hint: string } }>({
    method: 'POST',
    path: '/auth/mobile/pin-login',
    body,
    allowDuringIdentityTransition: true,
  });
}

export function logout(api: ApiCaller) {
  return api.request<{ logged_out: boolean }>({
    method: 'POST',
    path: '/auth/mobile/logout',
    allowDuringIdentityTransition: true,
  });
}

export function getMe(api: ApiCaller) {
  return api.request<MeData>({ method: 'GET', path: '/me' });
}

export function selectMembership(api: ApiCaller, companyId: number) {
  return api.request<{ membership: MeData['active_membership'] }>({
    method: 'POST',
    path: '/memberships/select',
    body: { company_id: companyId },
    allowDuringIdentityTransition: true,
  });
}

export function updatePreferences(api: ApiCaller, body: { locale?: string; preferred_theme?: string }) {
  return api.request<{ user: MeData['user'] }>({
    method: 'PATCH',
    path: '/me/preferences',
    body,
  });
}

export function getSubscriptionCurrent(api: ApiCaller) {
  return api.request<SubscriptionCurrentData>({ method: 'GET', path: '/subscription/current' });
}
