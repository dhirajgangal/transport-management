export type FieldErrors = Record<string, string[]>

export class ApiRequestError extends Error {
  readonly status: number
  readonly code: string
  readonly fieldErrors: FieldErrors

  constructor(status: number, code: string, message: string, fieldErrors: FieldErrors = {}) {
    super(message)
    this.status = status
    this.code = code
    this.fieldErrors = fieldErrors
  }
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null
}

export function parseApiError(status: number, body: unknown): ApiRequestError {
  if (isRecord(body) && body.success === false && isRecord(body.error)) {
    const code = typeof body.error.code === 'string' ? body.error.code : 'request_failed'
    const message = typeof body.error.message === 'string' ? body.error.message : 'Request failed'
    return new ApiRequestError(status, code, message)
  }

  if (isRecord(body) && isRecord(body.errors)) {
    const fieldErrors: FieldErrors = {}
    for (const [key, value] of Object.entries(body.errors)) {
      if (Array.isArray(value)) {
        fieldErrors[key] = value.filter((item): item is string => typeof item === 'string')
      }
    }
    const message = typeof body.message === 'string' ? body.message : 'Validation failed'
    return new ApiRequestError(status, 'validation_failed', message, fieldErrors)
  }

  if (status === 429) return new ApiRequestError(status, 'too_many_requests', 'Too many attempts. Wait a minute and try again.')
  if (status >= 500) return new ApiRequestError(status, 'server_error', 'The server could not complete the request.')
  if (status === 419) return new ApiRequestError(status, 'csrf_mismatch', 'The session token expired. Refresh and try again.')
  if (status === 401) return new ApiRequestError(status, 'unauthenticated', 'Authentication required.')
  if (status === 403) return new ApiRequestError(status, 'forbidden', 'Platform administrator access required.')
  return new ApiRequestError(status, 'request_failed', 'Request failed')
}
