export class ApiError extends Error {
  readonly code: string
  readonly status: number
  readonly details: Record<string, string[]>

  constructor(code: string, message: string, status: number, details: Record<string, string[]> = {}) {
    super(message)
    this.code = code
    this.status = status
    this.details = details
  }
}

type ErrorEnvelope = {
  error?: {
    code?: string
    message?: string
    details?: Record<string, string[]>
  }
}

export async function api<T>(path: string, init: {
  method?: string
  body?: unknown
  token?: string | null
  businessId?: number | null
  idempotencyKey?: string
} = {}): Promise<T> {
  const headers = new Headers({ Accept: 'application/json' })
  if (init.body !== undefined) {
    headers.set('Content-Type', 'application/json')
  }
  if (init.token) {
    headers.set('Authorization', `Bearer ${init.token}`)
  }
  if (init.businessId) {
    headers.set('X-Business-Id', String(init.businessId))
  }
  if (init.idempotencyKey) {
    headers.set('Idempotency-Key', init.idempotencyKey)
  }

  const response = await fetch(`/api/v1${path}`, {
    method: init.method ?? (init.body === undefined ? 'GET' : 'POST'),
    headers,
    body: init.body === undefined ? undefined : JSON.stringify(init.body),
  })

  const payload = (await response.json().catch(() => null)) as (T & ErrorEnvelope) | null
  if (!response.ok) {
    throw new ApiError(
      payload?.error?.code ?? 'http_error',
      payload?.error?.message ?? 'Request failed.',
      response.status,
      payload?.error?.details ?? {},
    )
  }

  return payload as T
}
