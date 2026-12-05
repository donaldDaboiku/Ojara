import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useState, type FormEvent } from 'react'
import { Link } from 'react-router-dom'
import { assistantAccess } from '../access.ts'
import { api, ApiError } from '../api.ts'
import { copy } from '../copy.ts'
import { formatNaira } from '../formatNaira.ts'
import { useSession } from '../session.ts'
import styles from '../ui.module.css'

type Proposal = {
  id: number
  status: string
  kind: string
  payload: { amount?: string, paid?: string, quantity?: string, unit_price?: string }
  source_text: string
  result_id: string | null
}

type Reply = { outcome: string, message: string, proposal?: Proposal }

export default function Assistant() {
  const client = useQueryClient()
  const token = useSession((state) => state.token)
  const businessId = useSession((state) => state.businessId)
  const role = useSession((state) => state.businesses.find((business) => business.id === businessId)?.role)
  const allowed = assistantAccess(role)
  const [text, setText] = useState('')
  const [reply, setReply] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)

  const proposals = useQuery({
    queryKey: ['proposals', businessId],
    enabled: Boolean(token && businessId && allowed),
    queryFn: () => api<{ data: Proposal[] }>('/assistant/proposals', { token, businessId }),
  })

  async function ask(event: FormEvent) {
    event.preventDefault()
    setError(null)
    try {
      const result = await api<{ data: Reply }>('/assistant/messages', { token, businessId, body: { text } })
      setReply(result.data.message)
      setText('')
      await client.invalidateQueries({ queryKey: ['proposals', businessId] })
    } catch (caught) {
      setError(caught instanceof ApiError ? caught.message : 'That did not send.')
    }
  }

  async function act(id: number, path: string, body?: unknown) {
    setError(null)
    try {
      await api(`/assistant/proposals/${id}/${path}`, {
        token,
        businessId,
        body: body ?? {},
        idempotencyKey: path === 'confirm' ? crypto.randomUUID() : undefined,
      })
      setReply(path === 'confirm' ? 'Confirmed. The books have been updated.' : 'Updated.')
      await client.invalidateQueries({ queryKey: ['proposals', businessId] })
    } catch (caught) {
      setError(caught instanceof ApiError ? caught.message : 'That did not save.')
    }
  }

  return (
    <main className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.parent}>{copy.parent}</p>
          <h1 className={styles.brand}>Assistant</h1>
        </div>
        <Link to="/admin">Back to the business</Link>
      </header>
      <p className={styles.notice}>The assistant prepares a sale, an expense, or a purchase from pasted receipt lines. Nothing is posted until you confirm. A photo of a receipt cannot be read yet. Voice and WhatsApp need a connection.</p>
      {error ? <p className={styles.error}>{error}</p> : null}
      {reply ? <p className={styles.notice}>{reply}</p> : null}
      {allowed ? (
        <>
        <form className={styles.stack} onSubmit={ask}>
          <textarea className={styles.input} value={text} onChange={(event) => setText(event.target.value)} placeholder="For example: Record transport 1500 cash" required />
          <button className={styles.button} type="submit">Ask</button>
        </form>
        <form className={styles.stack} onSubmit={async (event) => {
          event.preventDefault()
          const form = event.currentTarget
          setError(null)
          try {
            const result = await api<{ data: Reply }>('/assistant/receipts', {
              token,
              businessId,
              body: { text: String(new FormData(form).get('receipt') ?? '') },
            })
            setReply(result.data.message)
            form.reset()
            await client.invalidateQueries({ queryKey: ['proposals', businessId] })
          } catch (caught) {
            setError(caught instanceof ApiError ? caught.message : 'That did not send.')
          }
        }}>
          <textarea className={styles.input} name="receipt" placeholder={'Mama Rice\nRice 2 x 50000\nTransport 4000\nPaid 0'} required />
          <button className={styles.button} type="submit">Read the receipt</button>
        </form>
        </>
      ) : <p>Your role cannot use the assistant.</p>}
      <section className={styles.stack}>
        {(proposals.data?.data ?? []).map((proposal) => (
          <article className={styles.card} key={proposal.id}>
            <p>{proposal.kind} · {proposal.status}</p>
            <p>{proposal.source_text}</p>
            {proposal.payload.amount ? <p>{formatNaira(proposal.payload.amount)}</p> : null}
            {proposal.payload.unit_price ? <p>Price {formatNaira(proposal.payload.unit_price)} · paid {formatNaira(proposal.payload.paid ?? '0')}</p> : null}
            {proposal.status === 'pending' ? (
              <form className={styles.actions} onSubmit={(event) => {
                event.preventDefault()
                const amount = String(new FormData(event.currentTarget).get('amount') ?? '')
                if (amount) void act(proposal.id, 'revisions', proposal.kind === 'expense' ? { amount } : { paid: amount })
              }}>
                <button className={styles.button} type="button" onClick={() => { void act(proposal.id, 'confirm') }}>Confirm</button>
                <button className={styles.secondary} type="button" onClick={() => { void act(proposal.id, 'reject') }}>Reject</button>
                <input className={styles.input} name="amount" placeholder="New amount" inputMode="decimal" />
                <button className={styles.secondary} type="submit">Change the amount</button>
              </form>
            ) : null}
          </article>
        ))}
      </section>
    </main>
  )
}
