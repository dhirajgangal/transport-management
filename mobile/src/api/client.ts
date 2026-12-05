import type { components } from '../../../packages/api-contract/schema';

import type { ClassifiedError } from '@/api/errors';
import { classifyHttpError, parseRetryAfter, shouldEndSession } from '@/api/errors';
import {
  beginRequest,
  endRequest,
  identityChangedError,
  identityHeaderMatches,
  isCurrentGeneration,
  isProtectedWorkPaused,
  reportSessionExpired,
} from '@/session/identityBoundary';

export type MobileLoginRequest = components['schemas']['MobileLoginRequest'];

export type PageMeta = {
  page?: number;
  current_page?: number;
  last_page?: number;
  per_page?: number;
  total?: number;
  pagination?: {
    current_page?: number;
    last_page?: number;
    per_page?: number;
    total?: number;
  };
};

export type ApiSuccess<T> = {
  data: T;
  meta: PageMeta | null;
  requestId: string | null;
};

export type RequestOptions = {
  method: 'GET' | 'POST' | 'PATCH' | 'PUT' | 'DELETE';
  path: string;
  body?: unknown;
  formData?: FormData;
  idempotencyKey?: string;
  headers?: Record<string, string>;
  signal?: AbortSignal;
  timeoutMs?: number;
  /** Session lifecycle calls (login, logout, membership select) that must run while protected work is paused. */
  allowDuringIdentityTransition?: boolean;
};

export type ApiCaller = {
  request<T>(options: RequestOptions): Promise<ApiSuccess<T>>;
};

const DEFAULT_TIMEOUT_MS = 20000;

export function createApiClient(deps: {
  baseUrl: string;
  getToken: () => Promise<string | null>;
  getCompanyId: () => string | null;
  fetchImpl?: typeof fetch;
  timeoutMs?: number;
  deviceOnline?: () => boolean;
  onFailure?: (error: ClassifiedError) => void;
  onSuccess?: () => void;
}): ApiCaller {
  const fetchImpl = deps.fetchImpl ?? fetch;

  return {
    async request<T>(options: RequestOptions): Promise<ApiSuccess<T>> {
      if (!deps.baseUrl) {
        const missing: ClassifiedError = {
          kind: 'config',
          status: null,
          code: 'config',
          message: 'API base URL is not configured.',
          fieldErrors: {},
          requestId: null,
        };
        throw missing;
      }

      if (isProtectedWorkPaused() && !options.allowDuringIdentityTransition) {
        throw identityChangedError();
      }
      const headerCompanyId = deps.getCompanyId();
      if (!identityHeaderMatches(headerCompanyId)) {
        throw identityChangedError();
      }

      const requestId = createRequestId();
      const controller = new AbortController();
      const generation = beginRequest(controller);
      const timeoutMs = options.timeoutMs ?? deps.timeoutMs ?? DEFAULT_TIMEOUT_MS;
      const timer = setTimeout(() => controller.abort(), timeoutMs);
      const onAbort = () => controller.abort();
      options.signal?.addEventListener('abort', onAbort);

      try {
        if (!isCurrentGeneration(generation)) {
          throw identityChangedError();
        }

        const headers = new Headers();
        headers.set('Accept', 'application/json');
        for (const [name, value] of Object.entries(options.headers ?? {})) headers.set(name, value);
        const token = await deps.getToken();
        if (!isCurrentGeneration(generation)) {
          throw identityChangedError();
        }
        if (token) {
          headers.set('Authorization', `Bearer ${token}`);
        }
        const companyId = deps.getCompanyId();
        if (companyId) {
          headers.set('X-Company-Id', companyId);
        }
        if (options.idempotencyKey) {
          headers.set('Idempotency-Key', options.idempotencyKey);
        }

        let body: BodyInit | undefined;
        if (options.formData) {
          body = options.formData;
        } else if (options.body !== undefined) {
          headers.set('Content-Type', 'application/json');
          body = JSON.stringify(options.body);
        }

        const response = await fetchImpl(`${deps.baseUrl}${options.path}`, {
          method: options.method,
          headers,
          body,
          signal: controller.signal,
        });

        if (!isCurrentGeneration(generation)) {
          throw identityChangedError();
        }

        const responseRequestId = response.headers.get('x-request-id') ?? requestId;
        const mayAskToWait = response.status === 429 || response.status === 503;
        const retryAfterSeconds = mayAskToWait
          ? parseRetryAfter(response.headers.get('retry-after'), response.headers.get('date'))
          : undefined;
        // A cut-off 429 or 503 body must not lose the status or its wait.
        const parsed = await parseJson(response).catch((error: unknown) => {
          if (mayAskToWait) return null;
          throw error;
        });

        if (!isCurrentGeneration(generation)) {
          throw identityChangedError();
        }

        if (!response.ok) {
          const failure = classifyHttpError({
            status: response.status,
            body: parsed,
            requestId: responseRequestId,
            deviceOnline: deps.deviceOnline?.(),
          });
          const classified = retryAfterSeconds === undefined ? failure : { ...failure, retryAfterSeconds };
          if (shouldEndSession(classified)) {
            reportSessionExpired(generation, classified);
          }
          deps.onFailure?.(classified);
          throw classified;
        }

        const record = isRecord(parsed) ? parsed : {};
        const data = (record.data ?? record) as T;
        const meta = isRecord(record.meta) ? (record.meta as PageMeta) : null;
        deps.onSuccess?.();
        return { data, meta, requestId: responseRequestId };
      } catch (error) {
        if (isClassified(error)) {
          throw error;
        }
        if (!isCurrentGeneration(generation)) {
          throw identityChangedError();
        }
        const aborted = controller.signal.aborted;
        const timedOut = aborted && !options.signal?.aborted;
        const classified = classifyHttpError({
          status: null,
          body: null,
          networkFailure: !aborted,
          timedOut,
          aborted: aborted && !timedOut,
          deviceOnline: deps.deviceOnline?.(),
          requestId,
        });
        deps.onFailure?.(classified);
        throw classified;
      } finally {
        clearTimeout(timer);
        options.signal?.removeEventListener('abort', onAbort);
        endRequest(controller);
      }
    },
  };
}

async function parseJson(response: Response): Promise<unknown> {
  const text = await response.text();
  if (!text) {
    return null;
  }
  try {
    return JSON.parse(text) as unknown;
  } catch {
    return { message: text };
  }
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null;
}

function isClassified(error: unknown): error is ClassifiedError {
  return isRecord(error) && typeof error.kind === 'string' && typeof error.code === 'string';
}

function createRequestId(): string {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID();
  }
  return `req-${Date.now()}`;
}
