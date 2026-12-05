import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { useNavigate, Link } from 'react-router-dom'
import { adminAccess } from '../access.ts'
import { api } from '../api.ts'
import { copy } from '../copy.ts'
import { formatNaira } from '../formatNaira.ts'
import { useSession, type Membership } from '../session.ts'
import styles from '../ui.module.css'

type Current = Membership
type Branch = { id: number, name: string, is_default: boolean }
type Settings = {
  currency: string
  timezone: string
  business_day_cutoff: string
  allow_negative_stock: boolean
  vat_enabled: boolean
}
type Member = { id: number, name: string, phone: string, role: string | null }
type Trial = { debit: string, credit: string, accounts: { code: string, name: string, debit: string, credit: string }[] }
type AuditRow = { id: number, action: string, created_at: string | null }

const roles = ['Owner', 'Administrator', 'Manager', 'Cashier', 'Storekeeper', 'Accountant']

export default function Admin() {
  const navigate = useNavigate()
  const client = useQueryClient()
  const token = useSession((state) => state.token)
  const businessId = useSession((state) => state.businessId)
  const businesses = useSession((state) => state.businesses)
  const chooseBusiness = useSession((state) => state.chooseBusiness)
  const logout = useSession((state) => state.logout)
  const [error, setError] = useState<string | null>(null)

  const directory = useQuery({
    queryKey: ['businesses', token],
    enabled: Boolean(token),
    queryFn: () => api<{ data: Membership[] }>('/businesses', { token }),
  })

  const current = useQuery({
    queryKey: ['admin', businessId],
    enabled: Boolean(token && businessId),
    queryFn: async () => {
      const [business, branches, settings, members] = await Promise.all([
        api<{ data: Current }>(`/businesses/current`, { token, businessId }),
        api<{ data: Branch[] }>('/branches', { token, businessId }),
        api<{ data: Settings }>('/settings', { token, businessId }),
        api<{ data: Member[] }>('/members', { token, businessId }),
      ])
      return { business: business.data, branches: branches.data, settings: settings.data, members: members.data }
    },
  })

  const access = adminAccess(current.data?.business.role)
  const trial = useQuery({
    queryKey: ['trial', businessId],
    enabled: Boolean(token && businessId && access.trialBalance && current.data),
    queryFn: () => api<{ data: Trial }>('/reports/trial-balance', { token, businessId }),
  })
  const audit = useQuery({
    queryKey: ['audit', businessId],
    enabled: Boolean(token && businessId && access.audit && current.data),
    queryFn: () => api<{ data: AuditRow[] }>('/audit-logs', { token, businessId }),
  })

  const options = directory.data?.data ?? businesses
  const branch = current.data?.branches.find((item) => item.is_default) ?? current.data?.branches[0]
  const booksAreEmpty = !trial.data || (trial.data.data.debit === '0.0000' && trial.data.data.credit === '0.0000')

  async function saveBusiness(form: FormData) {
    setError(null)
    try {
      await api('/businesses/current', {
        method: 'PATCH',
        token,
        businessId,
        body: { name: String(form.get('name') ?? ''), type: String(form.get('type') ?? '') },
      })
      await client.invalidateQueries({ queryKey: ['admin', businessId] })
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : 'Could not save the business.')
    }
  }

  async function saveSettings(form: FormData) {
    setError(null)
    try {
      await api('/settings', {
        method: 'PATCH',
        token,
        businessId,
        body: {
          allow_negative_stock: form.get('allow_negative_stock') === 'on',
          vat_enabled: form.get('vat_enabled') === 'on',
        },
      })
      await client.invalidateQueries({ queryKey: ['admin', businessId] })
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : 'Could not save settings.')
    }
  }

  return (
    <main className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.parent}>{copy.parent}</p>
          <h1 className={styles.wordmark}>{copy.brand}</h1>
        </div>
        <button
          className={styles.secondary}
          type="button"
          onClick={async () => {
            navigate('/')
            await api('/auth/logout', { method: 'POST', token }).catch(() => undefined)
            logout()
          }}
        >
          Log out
        </button>
      </header>

      <label className={styles.label}>
        Business
        <select
          className={styles.select}
          value={businessId ?? ''}
          onChange={(event) => chooseBusiness(Number(event.target.value))}
        >
          {options.map((business) => (
            <option key={business.id} value={business.id}>{business.name}</option>
          ))}
        </select>
      </label>

      <nav className={styles.nav}>
        <Link to="/books">Shop books</Link>
        <Link to="/stock">Stock and suppliers</Link>
        <Link to="/assistant">Assistant</Link>
        <Link to="/onboarding">Add a business</Link>
      </nav>

      {current.isLoading ? <p>Loading the business…</p> : null}
      {current.data ? (
        <section className={styles.stack}>
          <article className={styles.card}>
            <h2>{current.data.business.name}</h2>
            <p>{current.data.business.type} · {current.data.business.role}</p>
            <p>Default branch: {branch?.name ?? 'None'}</p>
          </article>

          <article className={styles.card}>
            <h2>Settings</h2>
            <p>Currency {current.data.settings.currency}</p>
            <p>Timezone {current.data.settings.timezone}</p>
            <p>Business day cutoff {current.data.settings.business_day_cutoff}</p>
            <p>Negative stock {current.data.settings.allow_negative_stock ? 'allowed' : 'blocked'}</p>
            <p>VAT {current.data.settings.vat_enabled ? 'on' : 'off'}</p>
            {access.edit ? (
            <form className={styles.stack} action={saveSettings} key={`settings-${current.data.business.id}`}>
                <label className={styles.label}>
                  <input name="allow_negative_stock" type="checkbox" defaultChecked={current.data.settings.allow_negative_stock} />
                  Allow negative stock
                </label>
                <label className={styles.label}>
                  <input name="vat_enabled" type="checkbox" defaultChecked={current.data.settings.vat_enabled} />
                  VAT enabled
                </label>
                <button className={styles.secondary} type="submit">Save settings</button>
              </form>
            ) : null}
          </article>

          {access.edit ? (
            <form className={styles.card} action={saveBusiness} key={`profile-${current.data.business.id}`}>
              <h2>Business profile</h2>
              <label className={styles.label}>
                Name
                <input className={styles.input} name="name" defaultValue={current.data.business.name} />
              </label>
              <label className={styles.label}>
                Type
                <select className={styles.select} name="type" defaultValue={current.data.business.type}>
                  {['retail', 'service', 'job', 'hybrid'].map((type) => <option key={type}>{type}</option>)}
                </select>
              </label>
              <button className={styles.secondary} type="submit">Save profile</button>
            </form>
          ) : null}

          <article className={styles.card}>
            <h2>People</h2>
            {current.data.members.map((member) => (
              <div className={styles.row} key={member.id}>
                <span>{member.name}<br /><span className={styles.muted}>{member.phone}</span></span>
                {access.members ? (
                  <select
                    className={styles.select}
                    value={member.role ?? ''}
                    onChange={async (event) => {
                      setError(null)
                      try {
                        await api(`/members/${member.id}`, {
                          method: 'PATCH',
                          token,
                          businessId,
                          body: { role: event.target.value },
                        })
                        await client.invalidateQueries({ queryKey: ['admin', businessId] })
                      } catch (caught) {
                        setError(caught instanceof Error ? caught.message : 'Could not change the role.')
                      }
                    }}
                  >
                    {roles.map((role) => <option key={role}>{role}</option>)}
                  </select>
                ) : <span>{member.role}</span>}
              </div>
            ))}
          </article>

          {access.trialBalance ? (
            <article className={styles.card}>
              <h2>Trial balance</h2>
              {trial.isLoading ? <p>Loading the books…</p> : null}
              {!trial.isLoading && booksAreEmpty ? <p>{copy.emptyBooks}</p> : null}
              {!trial.isLoading && !booksAreEmpty ? (
                <p>Debit {formatNaira(trial.data?.data.debit ?? '0')} · Credit {formatNaira(trial.data?.data.credit ?? '0')}</p>
              ) : null}
            </article>
          ) : null}

          {access.audit ? (
            <article className={styles.card}>
              <h2>Audit</h2>
              {(audit.data?.data.length ?? 0) === 0 ? <p>No audit rows yet.</p> : audit.data?.data.map((row) => (
                <p key={row.id}>{row.action}</p>
              ))}
            </article>
          ) : null}
        </section>
      ) : null}
      {error ? <p className={styles.error}>{error}</p> : null}
    </main>
  )
}
