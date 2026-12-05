import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { Link } from 'react-router-dom'
import { booksAccess } from '../access.ts'
import { api, ApiError } from '../api.ts'
import { copy } from '../copy.ts'
import { formatNaira } from '../formatNaira.ts'
import { postOrKeep, queueChanged, wasKept } from '../offline.ts'
import { useSession } from '../session.ts'
import { SyncBar } from '../SyncBar.tsx'
import styles from '../ui.module.css'

type Product = { id: number, name: string, unit: string, sell_price: string, unit_cost: string, barcode?: string | null }
type Customer = { id: number, name: string, phone: string | null }
type Branch = { id: number, name: string, is_default: boolean }
type Account = { id: number, code: string, name: string }
type SaleResult = { total: string, paid: string, credit: string }
type PaymentResult = { amount: string, applied: string, deposit: string }
type Cashbook = { accounts: { code: string, name: string, debit: string, credit: string }[] }
type Daily = { sales: string, cash_sales: string, credit_sales: string, expenses: string }
type Receivables = { control: string, subledger: string, customers: { id: number, name: string, balance: string }[] }

function today(): string {
  const now = new Date()
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`
}

function message(caught: unknown): string {
  return caught instanceof ApiError ? caught.message : 'That did not save.'
}

export default function Books() {
  const client = useQueryClient()
  const token = useSession((state) => state.token)
  const businessId = useSession((state) => state.businessId)
  const role = useSession((state) => state.businesses.find((business) => business.id === businessId)?.role)
  const access = booksAccess(role)
  const [notice, setNotice] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [date, setDate] = useState(today())
  const [productId, setProductId] = useState('')
  const [price, setPrice] = useState('')

  const branches = useQuery({
    queryKey: ['branches', businessId],
    enabled: Boolean(token && businessId),
    queryFn: () => api<{ data: Branch[] }>('/branches', { token, businessId }),
  })
  const products = useQuery({
    queryKey: ['products', businessId],
    enabled: Boolean(token && businessId),
    queryFn: () => api<{ data: Product[] }>('/products', { token, businessId }),
  })
  const customers = useQuery({
    queryKey: ['customers', businessId],
    enabled: Boolean(token && businessId),
    queryFn: () => api<{ data: Customer[] }>('/customers', { token, businessId }),
  })
  const accounts = useQuery({
    queryKey: ['accounts', businessId],
    enabled: Boolean(token && businessId && access.expenses),
    queryFn: () => api<{ data: Account[] }>('/accounts', { token, businessId }),
  })
  const receivables = useQuery({
    queryKey: ['receivables', businessId],
    enabled: Boolean(token && businessId && access.books),
    queryFn: () => api<{ data: Receivables }>('/reports/receivables', { token, businessId }),
  })

  const branchId = branches.data?.data.find((branch) => branch.is_default)?.id ?? branches.data?.data[0]?.id
  const expenses = (accounts.data?.data ?? []).filter((account) => account.code.startsWith('6'))

  async function save(path: string, body: unknown, keys: string[], keep = false) {
    setError(null)
    setNotice(null)
    if (keep) {
      if (!token || !businessId) throw new Error('Sign in again.')
      const outcome = await postOrKeep({ path, body, token, businessId })
      if (outcome.kept) {
        queueChanged()
        return { kept: true as const }
      }
      await Promise.all(keys.map((key) => client.invalidateQueries({ queryKey: [key, businessId] })))
      return outcome.data
    }
    const result = await api<{ data: unknown }>(path, {
      token,
      businessId,
      body,
      idempotencyKey: crypto.randomUUID(),
    })
    await Promise.all(keys.map((key) => client.invalidateQueries({ queryKey: [key, businessId] })))
    return result.data
  }

  return (
    <main className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.parent}>{copy.parent}</p>
          <h1 className={styles.brand}>Shop books</h1>
        </div>
        <Link to="/admin">Back to the business</Link>
      </header>
      {error ? <p className={styles.error}>{error}</p> : null}
      {notice ? <p className={styles.notice}>{notice}</p> : null}
      <SyncBar />

      <section className={styles.stack}>
        <article className={styles.card}>
          <h2>Products</h2>
          {(products.data?.data ?? []).map((product) => (
            <p key={product.id}>{product.name} · {product.unit} · {formatNaira(product.sell_price)} · cost {formatNaira(product.unit_cost)}{product.barcode ? ` · ${product.barcode}` : ''}</p>
          ))}
          {access.products ? (
            <form className={styles.stack} onSubmit={async (event) => {
              event.preventDefault()
              const formElement = event.currentTarget
              const form = new FormData(formElement)
              try {
                await save('/products', {
                  name: String(form.get('name') ?? ''),
                  unit: String(form.get('unit') ?? ''),
                  sell_price: String(form.get('sell_price') ?? ''),
                  unit_cost: String(form.get('unit_cost') ?? ''),
                  reorder_level: String(form.get('reorder_level') ?? '') || null,
                  barcode: String(form.get('barcode') ?? '') || null,
                }, ['products'])
                formElement.reset()
                setNotice('Product saved.')
              } catch (caught) {
                setError(message(caught))
              }
            }}>
              <input className={styles.input} name="name" placeholder="Name" required />
              <input className={styles.input} name="unit" placeholder="Unit, such as bag" required />
              <input className={styles.input} name="sell_price" placeholder="Sell price" inputMode="decimal" required />
              <input className={styles.input} name="unit_cost" placeholder="Cost price" inputMode="decimal" required />
              <input className={styles.input} name="reorder_level" placeholder="Warn me when stock is at or below" inputMode="decimal" />
              <input className={styles.input} name="barcode" placeholder="Barcode, optional" />
              <button className={styles.button} type="submit">Save product</button>
            </form>
          ) : null}
        </article>

        <article className={styles.card}>
          <h2>Customers</h2>
          {(customers.data?.data ?? []).map((customer) => (
            <p key={customer.id}>{customer.name}{customer.phone ? ` · ${customer.phone}` : ''}</p>
          ))}
          {access.customers ? (
            <form className={styles.stack} onSubmit={async (event) => {
              event.preventDefault()
              const formElement = event.currentTarget
              const form = new FormData(formElement)
              try {
                await save('/customers', {
                  name: String(form.get('name') ?? ''),
                  phone: String(form.get('phone') ?? '') || null,
                }, ['customers'])
                formElement.reset()
                setNotice('Customer saved.')
              } catch (caught) {
                setError(message(caught))
              }
            }}>
              <input className={styles.input} name="name" placeholder="Name" required />
              <input className={styles.input} name="phone" placeholder="Phone, optional" />
              <button className={styles.button} type="submit">Save customer</button>
            </form>
          ) : null}
        </article>

        {access.sales ? (
          <form className={styles.card} onSubmit={async (event) => {
            event.preventDefault()
            const form = new FormData(event.currentTarget)
            const customer = String(form.get('customer_id') ?? '')
            try {
              const sale = await save('/sales', {
                branch_id: branchId,
                customer_id: customer ? Number(customer) : null,
                entry_date: String(form.get('entry_date') ?? date),
                paid: String(form.get('paid') ?? ''),
                tender: String(form.get('tender') ?? 'cash'),
                lines: [{
                  product_id: Number(productId),
                  quantity: String(form.get('quantity') ?? ''),
                  unit_price: price,
                }],
              }, ['receivables', 'products'], true) as SaleResult | { kept: true }
              if (wasKept(sale)) {
                setNotice('Saved on this phone. It will send when the connection is back.')
                return
              }
              setNotice(`Sale posted. Total ${formatNaira(sale.total)}, paid ${formatNaira(sale.paid)}, still owed ${formatNaira(sale.credit)}.`)
            } catch (caught) {
              setError(message(caught))
            }
          }}>
            <h2>Sale</h2>
            <div className={styles.actions}>
              <input className={styles.input} name="pack_barcode" placeholder="Barcode on the pack" />
              <button className={styles.secondary} type="button" onClick={async (event) => {
                const pack = event.currentTarget.form?.elements.namedItem('pack_barcode')
                const code = pack instanceof HTMLInputElement ? pack.value.trim() : ''
                if (!code) return
                try {
                  const found = await api<{ data: Product }>(`/barcodes/${encodeURIComponent(code)}`, { token, businessId })
                  setProductId(String(found.data.id))
                  setPrice(found.data.sell_price)
                  setNotice(`${found.data.name} selected.`)
                } catch (caught) {
                  setError(message(caught))
                }
              }}>Find</button>
            </div>
            <label className={styles.label}>Product
              <select className={styles.select} value={productId} required onChange={(event) => {
                const next = event.target.value
                setProductId(next)
                setPrice(products.data?.data.find((item) => String(item.id) === next)?.sell_price ?? '')
              }}>
                <option value="">Choose</option>
                {(products.data?.data ?? []).map((product) => <option key={product.id} value={product.id}>{product.name}</option>)}
              </select>
            </label>
            <input className={styles.input} name="quantity" placeholder="Quantity" inputMode="decimal" required />
            <input className={styles.input} value={price} onChange={(event) => setPrice(event.target.value)} placeholder="Unit price" inputMode="decimal" required />
            <input className={styles.input} name="paid" placeholder="Amount paid now" inputMode="decimal" required />
            <select className={styles.select} name="tender" defaultValue="cash">
              <option value="cash">Cash</option>
              <option value="bank">Bank</option>
              <option value="pos">POS</option>
            </select>
            <select className={styles.select} name="customer_id" defaultValue="">
              <option value="">Walk-in, no customer</option>
              {(customers.data?.data ?? []).map((customer) => <option key={customer.id} value={customer.id}>{customer.name}</option>)}
            </select>
            <input className={styles.input} name="entry_date" type="date" defaultValue={date} required />
            <button className={styles.button} type="submit">Post sale</button>
          </form>
        ) : null}

        {access.payments ? (
          <form className={styles.card} onSubmit={async (event) => {
            event.preventDefault()
            const form = new FormData(event.currentTarget)
            try {
              const payment = await save('/customer-payments', {
                branch_id: branchId,
                customer_id: Number(form.get('customer_id')),
                entry_date: String(form.get('entry_date') ?? date),
                amount: String(form.get('amount') ?? ''),
                tender: String(form.get('tender') ?? 'cash'),
              }, ['receivables']) as PaymentResult
              setNotice(`Payment saved. Applied ${formatNaira(payment.applied)}, held as deposit ${formatNaira(payment.deposit)}.`)
            } catch (caught) {
              setError(message(caught))
            }
          }}>
            <h2>Customer payment</h2>
            <select className={styles.select} name="customer_id" required defaultValue="">
              <option value="" disabled>Choose a customer</option>
              {(customers.data?.data ?? []).map((customer) => <option key={customer.id} value={customer.id}>{customer.name}</option>)}
            </select>
            <input className={styles.input} name="amount" placeholder="Amount" inputMode="decimal" required />
            <select className={styles.select} name="tender" defaultValue="cash">
              <option value="cash">Cash</option>
              <option value="bank">Bank</option>
              <option value="pos">POS</option>
            </select>
            <input className={styles.input} name="entry_date" type="date" defaultValue={date} required />
            <button className={styles.button} type="submit">Record payment</button>
          </form>
        ) : null}

        {access.expenses ? (
          <form className={styles.card} onSubmit={async (event) => {
            event.preventDefault()
            const form = new FormData(event.currentTarget)
            try {
              const saved = await save('/expenses', {
                branch_id: branchId,
                account_id: Number(form.get('account_id')),
                entry_date: String(form.get('entry_date') ?? date),
                amount: String(form.get('amount') ?? ''),
                tender: String(form.get('tender') ?? 'cash'),
                memo: String(form.get('memo') ?? '') || null,
              }, ['receivables'], true)
              if (wasKept(saved)) {
                setNotice('Saved on this phone. It will send when the connection is back.')
                return
              }
              setNotice('Expense saved.')
            } catch (caught) {
              setError(message(caught))
            }
          }}>
            <h2>Expense</h2>
            <select className={styles.select} name="account_id" required defaultValue="">
              <option value="" disabled>Choose an expense</option>
              {expenses.map((account) => <option key={account.id} value={account.id}>{account.name}</option>)}
            </select>
            <input className={styles.input} name="amount" placeholder="Amount" inputMode="decimal" required />
            <input className={styles.input} name="memo" placeholder="Note, optional" />
            <select className={styles.select} name="tender" defaultValue="cash">
              <option value="cash">Cash</option>
              <option value="bank">Bank</option>
              <option value="pos">POS</option>
            </select>
            <input className={styles.input} name="entry_date" type="date" defaultValue={date} required />
            <button className={styles.button} type="submit">Record expense</button>
          </form>
        ) : null}

        {access.opening ? (
          <form className={styles.card} onSubmit={async (event) => {
            event.preventDefault()
            const form = new FormData(event.currentTarget)
            const customer = String(form.get('customer_id') ?? '')
            const owed = String(form.get('owed') ?? '')
            try {
              const opening = await save('/opening-balances', {
                branch_id: branchId,
                entry_date: String(form.get('entry_date') ?? date),
                cash: String(form.get('cash') ?? '0'),
                inventory: String(form.get('inventory') ?? '0'),
                receivables: customer && owed ? [{ customer_id: Number(customer), amount: owed }] : [],
              }, ['receivables']) as { capital: string }
              setNotice(`Opening balances saved. Owner's capital ${formatNaira(opening.capital)}.`)
            } catch (caught) {
              setError(message(caught))
            }
          }}>
            <h2>Opening balances</h2>
            <input className={styles.input} name="cash" placeholder="Cash in hand" inputMode="decimal" required />
            <input className={styles.input} name="inventory" placeholder="Stock value" inputMode="decimal" required />
            <select className={styles.select} name="customer_id" defaultValue="">
              <option value="">No customer balance</option>
              {(customers.data?.data ?? []).map((customer) => <option key={customer.id} value={customer.id}>{customer.name}</option>)}
            </select>
            <input className={styles.input} name="owed" placeholder="What that customer already owes" inputMode="decimal" />
            <input className={styles.input} name="entry_date" type="date" defaultValue={date} required />
            <button className={styles.button} type="submit">Save opening balances</button>
          </form>
        ) : null}

        {access.books ? (
          <article className={styles.card}>
            <h2>Cashbook and daily summary</h2>
            <input className={styles.input} type="date" value={date} onChange={(event) => setDate(event.target.value)} />
            <button className={styles.secondary} type="button" onClick={async () => {
              setError(null)
              try {
                const [cashbook, daily] = await Promise.all([
                  api<{ data: Cashbook }>(`/reports/cashbook?date=${date}`, { token, businessId }),
                  api<{ data: Daily }>(`/reports/daily-summary?date=${date}`, { token, businessId }),
                ])
                const lines = cashbook.data.accounts.map((account) => `${account.name} in ${formatNaira(account.debit)}, out ${formatNaira(account.credit)}`).join(' · ')
                setNotice(`Sales ${formatNaira(daily.data.sales)}, cash sales ${formatNaira(daily.data.cash_sales)}, credit sales ${formatNaira(daily.data.credit_sales)}, expenses ${formatNaira(daily.data.expenses)}. ${lines || 'No cash movement.'}`)
              } catch (caught) {
                setError(message(caught))
              }
            }}>Show this day</button>
            <h2>What customers owe</h2>
            <p>Customer list {formatNaira(receivables.data?.data.subledger ?? '0')} · Accounts receivable {formatNaira(receivables.data?.data.control ?? '0')}</p>
            {(receivables.data?.data.customers ?? []).map((customer) => (
              <p key={customer.id}>{customer.name} · {formatNaira(customer.balance)}</p>
            ))}
          </article>
        ) : null}
      </section>
    </main>
  )
}
