import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { api } from '../api.ts'
import { useSession, type Membership } from '../session.ts'
import styles from '../ui.module.css'

const types = ['retail', 'service', 'job', 'hybrid'] as const

export default function Onboarding() {
  const navigate = useNavigate()
  const token = useSession((state) => state.token)
  const rememberBusiness = useSession((state) => state.rememberBusiness)
  const [name, setName] = useState('')
  const [type, setType] = useState<(typeof types)[number]>('retail')
  const [created, setCreated] = useState<Membership | null>(null)
  const [accountCount, setAccountCount] = useState(0)
  const [error, setError] = useState<string | null>(null)

  if (created) {
    return (
      <main className={styles.page}>
        <header className={styles.hero}>
          <p className={styles.parent}>GITSYSTEMNG</p>
          <h1 className={styles.brand}>Business ready</h1>
        </header>
        <article className={`${styles.card} ${styles.feature}`}>
          <p>{created.name} is set up as {created.type}. The default branch is Main, and the chart has {accountCount} accounts.</p>
        </article>
        <button className={styles.button} type="button" onClick={() => navigate('/admin')}>Open admin</button>
      </main>
    )
  }

  return (
    <main className={styles.page}>
      <header className={styles.hero}>
        <p className={styles.parent}>GITSYSTEMNG</p>
        <h1 className={styles.brand}>Your business</h1>
      </header>
      <p className={styles.notice}>Retail is the usual starting point. Service, job and hybrid are here too.</p>
      <form
        className={`${styles.stack} ${styles.sheet}`}
        onSubmit={async (event) => {
          event.preventDefault()
          setError(null)
          try {
            const result = await api<{ data: Membership }>('/businesses', {
              token,
              body: { name, type },
            })
            const accounts = await api<{ data: { id: number }[] }>('/accounts', {
              token,
              businessId: result.data.id,
            })
            rememberBusiness(result.data)
            setAccountCount(accounts.data.length)
            setCreated(result.data)
          } catch (caught) {
            setError(caught instanceof Error ? caught.message : 'Could not create the business.')
          }
        }}
      >
        <label className={styles.label}>
          Business name
          <input className={styles.input} value={name} onChange={(event) => setName(event.target.value)} required />
        </label>
        <label className={styles.label}>
          Type
          <select className={styles.select} value={type} onChange={(event) => setType(event.target.value as (typeof types)[number])}>
            {types.map((item) => <option key={item} value={item}>{item}</option>)}
          </select>
        </label>
        {error ? <p className={styles.error}>{error}</p> : null}
        <button className={styles.button} type="submit">Create business</button>
      </form>
    </main>
  )
}
