import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useEffect } from 'react'
import { outboxDb, retryQueued, syncOutbox, type Queued } from './offline.ts'
import { useSession } from './session.ts'
import styles from './ui.module.css'

export function SyncBar() {
  const client = useQueryClient()
  const token = useSession((state) => state.token)
  const businessId = useSession((state) => state.businessId)

  const rows = useQuery({
    queryKey: ['outbox', businessId],
    enabled: Boolean(businessId),
    queryFn: async (): Promise<Queued[]> => {
      if (!businessId) return []
      const db = outboxDb()
      if (token && navigator.onLine) {
        const before = (await db.outbox.toArray()).filter((row) => row.status === 'pending').length
        await syncOutbox(db, token)
        const after = (await db.outbox.toArray()).filter((row) => row.status === 'pending').length
        if (before !== after) {
          await client.invalidateQueries({ predicate: (query) => query.queryKey[0] !== 'outbox' })
        }
      }
      return db.outbox.where('businessId').equals(businessId).sortBy('id')
    },
  })

  useEffect(() => {
    const refresh = () => { void client.invalidateQueries({ queryKey: ['outbox', businessId] }) }
    window.addEventListener('online', refresh)
    window.addEventListener('ojara-outbox', refresh)
    return () => {
      window.removeEventListener('online', refresh)
      window.removeEventListener('ojara-outbox', refresh)
    }
  }, [businessId, client])

  const list = rows.data ?? []
  const waiting = list.filter((row) => row.status === 'pending')
  const blocked = list.filter((row) => row.status === 'conflict')
  const reload = () => client.invalidateQueries({ queryKey: ['outbox', businessId] })

  return (
    <article className={styles.card}>
      <p>Voice, receipt reading and WhatsApp need a connection.</p>
      {waiting.length > 0 ? <p>{waiting.length} saved on this phone, waiting to send.</p> : null}
      {blocked.map((row) => (
        <p key={row.id}>
          <span className={styles.error}>{row.detail}</span>
          <button className={styles.secondary} type="button" onClick={() => {
            if (!token || row.id === undefined) return
            void retryQueued(outboxDb(), row.id, token).then(() => reload())
          }}>Try again</button>
          <button className={styles.secondary} type="button" onClick={() => {
            if (row.id === undefined) return
            void outboxDb().outbox.delete(row.id).then(() => reload())
          }}>Remove</button>
        </p>
      ))}
      {waiting.length > 0 ? <button className={styles.button} type="button" onClick={() => { void reload() }}>Send now</button> : null}
    </article>
  )
}
