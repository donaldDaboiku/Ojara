import 'fake-indexeddb/auto'
import { afterEach, describe, expect, it } from 'vitest'
import { OutboxDb, retryQueued, syncOutbox } from './offline.ts'

const names: string[] = []

function db(): OutboxDb {
  const name = `ojara-test-${names.length}`
  names.push(name)
  return new OutboxDb(name)
}

afterEach(async () => {
  await Promise.all(names.splice(0).map((name) => new OutboxDb(name).delete()))
})

describe('offline outbox', () => {
  it('keeps a sale after the database is opened again', async () => {
    const first = db()
    await first.outbox.add({
      key: 'sale-key',
      businessId: 6,
      path: '/sales',
      body: '{"paid":"20000.0000"}',
      status: 'pending',
      detail: '',
    })
    first.close()

    const second = new OutboxDb(names[0]!)
    const rows = await second.outbox.toArray()
    expect(rows).toHaveLength(1)
    expect(rows[0]?.path).toBe('/sales')
    expect(rows[0]?.key).toBe('sale-key')
    second.close()
  })

  it('sends the same idempotency key when the first attempt never finished', async () => {
    const store = db()
    await store.outbox.add({
      key: 'same-key',
      businessId: 6,
      path: '/sales',
      body: '{"paid":"100.0000"}',
      status: 'pending',
      detail: '',
    })
    const keys: string[] = []
    let attempts = 0
    const send = (_url: string, init: RequestInit) => {
      attempts += 1
      keys.push(new Headers(init.headers).get('Idempotency-Key') ?? '')
      if (attempts === 1) return Promise.reject(new Error('offline'))
      return Promise.resolve(new Response('{"data":{"id":1}}', { status: 200 }))
    }

    await syncOutbox(store, 'token', send)
    await syncOutbox(store, 'token', send)

    expect(keys).toEqual(['same-key', 'same-key'])
    expect(await store.outbox.count()).toBe(0)
  })

  it('holds a conflicting copy until it is sent again', async () => {
    const store = db()
    const id = await store.outbox.add({
      key: 'conflict-key',
      businessId: 6,
      path: '/expenses',
      body: '{"amount":"10.0000"}',
      status: 'pending',
      detail: '',
    })
    let calls = 0
    const send = () => {
      calls += 1
      return Promise.resolve(new Response('{"error":{"code":"idempotency_mismatch"}}', { status: 409 }))
    }

    await syncOutbox(store, 'token', send)
    await syncOutbox(store, 'token', send)
    expect(calls).toBe(1)
    expect((await store.outbox.get(id))?.status).toBe('conflict')

    await retryQueued(store, id, 'token', () => Promise.resolve(new Response('{"data":{}}', { status: 200 })))
    expect(await store.outbox.count()).toBe(0)
  })
})
