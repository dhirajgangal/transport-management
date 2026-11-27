/**
 * API origin from EXPO_PUBLIC_API_BASE_URL.
 * The value is a URL, not a credential. Tokens are never read from the environment.
 */
export type AppEnvironment = 'development' | 'staging' | 'production';

export function readAppEnvironment(raw: string | undefined): AppEnvironment {
  if (raw === 'staging' || raw === 'production' || raw === 'development') {
    return raw;
  }
  return 'development';
}

export function readApiBaseUrl(raw: string | undefined): string {
  return (raw ?? '').trim().replace(/\/$/, '');
}

export const appEnvironment = readAppEnvironment(process.env.EXPO_PUBLIC_APP_ENV);
export const apiBaseUrl = readApiBaseUrl(process.env.EXPO_PUBLIC_API_BASE_URL);

export function assertSecureProductionUrl(url: string, environment: AppEnvironment): void {
  if (environment === 'production' && !url.startsWith('https://')) {
    throw new Error('Production API base URL must use HTTPS.');
  }
}
