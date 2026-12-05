import Dexie, { type Table } from 'dexie'
import { api, ApiError } from './api.ts'

export type Queued = {
  id?: number
  key: string
  businessId: number
  path: string
  body: string
  status: 'pending' | 'conflict'
  detail: string
}

export class OutboxDb extends Dexie {
  outbox!: Table<Queued, number>

  constructor(name: string) {
    super(name)
    this.version(1).stores({ outbox: '++id, &key, businessId' })
  }
}

let shared: OutboxDb | null = null

export function outboxDb(): OutboxDb {
  shared ??= new OutboxDb('ojara')
  return shared
}

export function wasKept(value: unknown): value is { kept: true } {
  return typeof value === 'object' && value !== null && 'kept' in value && value.kept === true
}

export async function postOrKeep(input: {
  path: string
  body: unknown
  token: string
  businessId: number
  db?: OutboxDb
}): Promise<{ kept: true } | { kept: false, data: unknown }> {
  const db = input.db ?? outboxDb()
  const key = crypto.randomUUID()
  const row: Queued = {
    key,
    businessId: input.businessId,
    path: input.path,
    body: JSON.stringify(input.body),
    status: 'pending',
    detail: '',
  }

  if (typeof navigator !== 'undefined' && navigator.onLine === false) {
    await db.outbox.add(row)
    return { kept: true }
  }

  try {
    const result = await api<{ data: unknown }>(input.path, {
      token: input.token,
      businessId: input.businessId,
      body: input.body,
      idempotencyKey: key,
    })
    return { kept: false, data: result.data }
  } catch (caught) {
    if (!(caught instanceof ApiError)) {
      await db.outbox.add(row)
      return { kept: true }
    }
    throw caught
  }
}

type Send = (url: string, init: RequestInit) => Promise<Response>

export async function syncOutbox(db: OutboxDb, token: string, send: Send = fetch): Promise<void> {
  const rows = (await db.outbox.toArray())
    .filter((row) => row.status === 'pending')
    .sort((left, right) => (left.id ?? 0) - (right.id ?? 0))

  for (const row of rows) {
    if (row.id === undefined) continue
    try {
      const response = await send(`/api/v1${row.path}`, {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          Authorization: `Bearer ${token}`,
          'X-Business-Id': String(row.businessId),
          'Idempotency-Key': row.key,
        },
        body: row.body,
      })
      if (response.ok) {
        await db.outbox.delete(row.id)
        continue
      }
      if (response.status >= 500) continue
      const payload = await response.json().catch(() => null) as { error?: { message?: string } } | null
      const detail = response.status === 409
        ? 'This copy does not match the one already sent.'
        : (payload?.error?.message ?? 'The shop rejected this.')
      await db.outbox.update(row.id, { status: 'conflict', detail })
    } catch {
      break
    }
  }
}

export async function retryQueued(db: OutboxDb, id: number, token: string, send?: Send): Promise<void> {
  await db.outbox.update(id, { status: 'pending', detail: '' })
  await syncOutbox(db, token, send)
}

export function queueChanged(): void {
  window.dispatchEvent(new Event('ojara-outbox'))
}
