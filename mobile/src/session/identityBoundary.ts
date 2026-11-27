import { QueryCache, QueryClient } from '@tanstack/react-query';

import { setActiveCompanyId, getActiveCompanyId } from '@/api/companyContext';
import type { ClassifiedError } from '@/api/errors';

/**
 * The verified identity that every authenticated request and tenant query belongs to.
 * `generation` increases on every sign-in, sign-out, session expiry and company switch.
 * Work started under an older generation must not affect the current one.
 */
export type Identity = {
  userId: number | null;
  companyId: number | null;
  generation: number;
};

export const IDENTITY_CHANGED = 'identity_changed';

let identity: Identity = { userId: null, companyId: null, generation: 0 };
const inflight = new Set<AbortController>();
const listeners = new Set<() => void>();
let expiryHandler: ((generation: number, error: ClassifiedError) => void) | null = null;
/** While true, protected API calls are refused. Session transitions release it only after the header and identity match. */
let protectedPaused = false;

export function createAppQueryClient(): QueryClient {
  return new QueryClient({
    queryCache: new QueryCache({
      onError: (_error, query) => {
        if (query.meta?.entryScreen && query.state.data !== undefined) {
          query.setState({ data: undefined, dataUpdatedAt: 0 });
        }
      },
    }),
    defaultOptions: {
      queries: { retry: false },
      mutations: { retry: false },
    },
  });
}

/** The single application query client. Tenant entries are removed on every identity transition. */
export const appQueryClient = createAppQueryClient();

export function currentIdentity(): Identity {
  return identity;
}

export function isCurrentGeneration(generation: number): boolean {
  return generation === identity.generation;
}

export function subscribeIdentity(listener: () => void): () => void {
  listeners.add(listener);
  return () => {
    listeners.delete(listener);
  };
}

export function isProtectedWorkPaused(): boolean {
  return protectedPaused;
}

/** Blocks new protected requests and aborts the previous identity's in-flight work. */
export function pauseProtectedWork(): void {
  protectedPaused = true;
  for (const controller of inflight) {
    controller.abort();
  }
  inflight.clear();
}

export function releaseProtectedWork(): void {
  protectedPaused = false;
}

/** True when a signed-in identity's company and the API company header are the same value. */
export function identityHeaderMatches(headerCompanyId: string | null = getActiveCompanyId()): boolean {
  if (identity.userId === null) {
    return headerCompanyId === null;
  }
  const expected = identity.companyId === null ? null : String(identity.companyId);
  return headerCompanyId === expected;
}

/**
 * Makes `next` the active identity and the company header in one step.
 * In-flight requests are aborted before the header changes, then tenant queries and mutations
 * are removed. Subscribers run only after the header and identity match.
 * Public queries (key prefix `public`) are kept.
 * Does not release a protected-work pause; the caller releases it after visible session state is updated.
 */
export function transitionIdentity(next: { userId: number | null; companyId: number | null }): Identity {
  for (const controller of inflight) {
    controller.abort();
  }
  inflight.clear();
  setActiveCompanyId(next.companyId);
  identity = { userId: next.userId, companyId: next.companyId, generation: identity.generation + 1 };
  const isTenant = (query: { queryKey: readonly unknown[] }) => query.queryKey[0] !== 'public';
  void appQueryClient.cancelQueries({ predicate: isTenant });
  appQueryClient.removeQueries({ predicate: isTenant });
  appQueryClient.getMutationCache().clear();
  for (const listener of listeners) {
    listener();
  }
  return identity;
}

/** Same boundary as `transitionIdentity`. Named for call sites that pause work around it. */
export function commitIdentity(next: { userId: number | null; companyId: number | null }): Identity {
  return transitionIdentity(next);
}

/** Registers a request so a transition can abort it. Returns the generation it belongs to. */
export function beginRequest(controller: AbortController): number {
  inflight.add(controller);
  return identity.generation;
}

export function endRequest(controller: AbortController): void {
  inflight.delete(controller);
}

export function identityChangedError(): ClassifiedError {
  return {
    kind: 'cancelled',
    status: null,
    code: IDENTITY_CHANGED,
    message: 'The signed-in user or company changed.',
    fieldErrors: {},
    requestId: null,
  };
}

export function isIdentityChanged(error: unknown): boolean {
  return typeof error === 'object' && error !== null && (error as { code?: unknown }).code === IDENTITY_CHANGED;
}

export function setSessionExpiryHandler(handler: ((generation: number, error: ClassifiedError) => void) | null): void {
  expiryHandler = handler;
}

/** Called by the API runtime for a session-ending response. Stale generations are ignored. */
export function reportSessionExpired(generation: number, error: ClassifiedError): void {
  if (!isCurrentGeneration(generation) || identity.userId === null) {
    return;
  }
  expiryHandler?.(generation, error);
}

export type TenantKey = readonly ['tenant', number | null, number | null, ...unknown[]];

/** Key for tenant data: always carries the verified user and company. Never put a token in a key. */
export function tenantKey(scope: Pick<Identity, 'userId' | 'companyId'>, ...parts: unknown[]): TenantKey {
  return ['tenant', scope.userId, scope.companyId, ...parts];
}

/** Key for data that does not depend on who is signed in. */
export function publicKey(...parts: unknown[]): readonly ['public', ...unknown[]] {
  return ['public', ...parts];
}

let chain: Promise<unknown> = Promise.resolve();

/** Runs session lifecycle work one task at a time, so cleanup of an old session finishes before the next sign-in writes a token. */
export function runExclusive<T>(task: () => Promise<T>): Promise<T> {
  const run = chain.then(task, task);
  chain = run.catch(() => undefined);
  return run;
}

/** Test-only reset of module state. */
export function resetIdentityBoundaryForTests(): void {
  for (const controller of inflight) {
    controller.abort();
  }
  inflight.clear();
  identity = { userId: null, companyId: null, generation: 0 };
  protectedPaused = false;
  expiryHandler = null;
  setActiveCompanyId(null);
  appQueryClient.clear();
  chain = Promise.resolve();
}
