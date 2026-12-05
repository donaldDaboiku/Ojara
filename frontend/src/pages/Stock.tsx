import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { Link } from 'react-router-dom'
import { stockAccess } from '../access.ts'
import { api, ApiError } from '../api.ts'
import { copy } from '../copy.ts'
import { formatNaira } from '../formatNaira.ts'
import { postOrKeep, queueChanged, wasKept } from '../offline.ts'
import { useSession } from '../session.ts'
import { SyncBar } from '../SyncBar.tsx'
import styles from '../ui.module.css'

type Named = { id: number, name: string }
type Branch = { id: number, name: string, is_default: boolean }
type Product = Named & { unit: string }
type Profit = { gross_profit: string, net_profit: string, sales: string, cost: string, expenses: string }
type Flow = { inflow: string, outflow: string }
type Payables = { control: string, subledger: string, suppliers: { id: number, name: string, balance: string }[] }
type Low = { id: number, name: string, quantity: string, reorder_level: string }

function today(): string {
  const now = new Date()
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`
}

export default function Stock() {
  const client = useQueryClient()
  const token = useSession((state) => state.token)
  const businessId = useSession((state) => state.businessId)
  const role = useSession((state) => state.businesses.find((business) => business.id === businessId)?.role)
  const access = stockAccess(role)
  const [notice, setNotice] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)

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
  const suppliers = useQuery({
    queryKey: ['suppliers', businessId],
    enabled: Boolean(token && businessId),
    queryFn: () => api<{ data: Named[] }>('/suppliers', { token, businessId }),
  })
  const profit = useQuery({
    queryKey: ['profit', businessId],
    enabled: Boolean(token && businessId && access.reports),
    queryFn: () => api<{ data: Profit }>('/reports/profit', { token, businessId }),
  })
  const flow = useQuery({
    queryKey: ['cash-flow', businessId],
    enabled: Boolean(token && businessId && access.reports),
    queryFn: () => api<{ data: Flow }>(`/reports/cash-flow?from=${today()}&to=${today()}`, { token, businessId }),
  })
  const payables = useQuery({
    queryKey: ['payables', businessId],
    enabled: Boolean(token && businessId && access.reports),
    queryFn: () => api<{ data: Payables }>('/reports/payables', { token, businessId }),
  })

  const branchId = branches.data?.data.find((branch) => branch.is_default)?.id ?? branches.data?.data[0]?.id
  const low = useQuery({
    queryKey: ['low-stock', businessId, branchId],
    enabled: Boolean(token && businessId && branchId && access.stock),
    queryFn: () => api<{ data: Low[] }>(`/reports/low-stock?branch_id=${branchId}`, { token, businessId }),
  })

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
    const result = await api<{ data: unknown }>(path, { token, businessId, body, idempotencyKey: crypto.randomUUID() })
    await Promise.all(keys.map((key) => client.invalidateQueries({ queryKey: [key, businessId] })))
    return result.data
  }

  async function openPdf(path: string) {
    const response = await fetch(`/api/v1${path}`, {
      headers: { Authorization: `Bearer ${token}`, 'X-Business-Id': String(businessId), Accept: 'application/pdf' },
    })
    if (!response.ok) {
      setError('The document could not be opened.')
      return
    }
    window.open(URL.createObjectURL(await response.blob()), '_blank')
  }

  return (
    <main className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.parent}>{copy.parent}</p>
          <h1 className={styles.brand}>Stock and suppliers</h1>
        </div>
        <Link to="/admin">Back to the business</Link>
      </header>
      {error ? <p className={styles.error}>{error}</p> : null}
      {notice ? <p className={styles.notice}>{notice}</p> : null}
      <SyncBar />
      <section className={styles.stack}>
        {access.reports ? (
          <article className={styles.card}>
            <h2>Profit</h2>
            <p>Sales {formatNaira(profit.data?.data.sales ?? '0')} · Cost {formatNaira(profit.data?.data.cost ?? '0')}</p>
            <p>Gross profit {formatNaira(profit.data?.data.gross_profit ?? '0')} · Net profit {formatNaira(profit.data?.data.net_profit ?? '0')}</p>
            <p>Cash in today {formatNaira(flow.data?.data.inflow ?? '0')} · Cash out today {formatNaira(flow.data?.data.outflow ?? '0')}</p>
            <h2>What you owe suppliers</h2>
            <p>Supplier list {formatNaira(payables.data?.data.subledger ?? '0')} · Accounts payable {formatNaira(payables.data?.data.control ?? '0')}</p>
            {(payables.data?.data.suppliers ?? []).map((supplier) => <p key={supplier.id}>{supplier.name} · {formatNaira(supplier.balance)}</p>)}
          </article>
        ) : null}

        <article className={styles.card}>
          <h2>Suppliers</h2>
          {(suppliers.data?.data ?? []).map((supplier) => (
            <p key={supplier.id}>{supplier.name} {access.reports ? <button className={styles.secondary} type="button" onClick={() => openPdf(`/suppliers/${supplier.id}/statement`).catch(() => setError('The document could not be opened.'))}>Statement</button> : null}</p>
          ))}
          {access.suppliers ? (
            <form className={styles.stack} onSubmit={async (event) => {
              event.preventDefault()
              const formElement = event.currentTarget
              const form = new FormData(formElement)
              try {
                await save('/suppliers', { name: String(form.get('name') ?? ''), phone: String(form.get('phone') ?? '') || null }, ['suppliers'])
                formElement.reset()
                setNotice('Supplier saved.')
              } catch (caught) {
                setError(caught instanceof ApiError ? caught.message : 'That did not save.')
              }
            }}>
              <input className={styles.input} name="name" placeholder="Supplier name" required />
              <input className={styles.input} name="phone" placeholder="Phone, optional" />
              <button className={styles.button} type="submit">Save supplier</button>
            </form>
          ) : null}
        </article>

        {access.purchases ? (
          <form className={styles.card} onSubmit={async (event) => {
            event.preventDefault()
            const form = new FormData(event.currentTarget)
            const supplier = String(form.get('supplier_id') ?? '')
            try {
              const saved = await save('/purchases', {
                branch_id: branchId,
                supplier_id: supplier ? Number(supplier) : null,
                entry_date: String(form.get('entry_date') ?? today()),
                paid: String(form.get('paid') ?? '0'),
                transport: String(form.get('transport') ?? '0'),
                tender: String(form.get('tender') ?? 'cash'),
                lines: [{
                  product_id: Number(form.get('product_id')),
                  quantity: String(form.get('quantity') ?? ''),
                  unit_cost: String(form.get('unit_cost') ?? ''),
                }],
              }, ['profit', 'payables', 'low-stock', 'products'], true)
              setNotice(wasKept(saved)
                ? 'Saved on this phone. It will send when the connection is back.'
                : 'Purchase saved. Transport is included in the stock cost.')
            } catch (caught) {
              setError(caught instanceof ApiError ? caught.message : 'That did not save.')
            }
          }}>
            <h2>Purchase</h2>
            <select className={styles.select} name="product_id" required defaultValue="">
              <option value="" disabled>Product</option>
              {(products.data?.data ?? []).map((product) => <option key={product.id} value={product.id}>{product.name}</option>)}
            </select>
            <input className={styles.input} name="quantity" placeholder="Quantity" inputMode="decimal" required />
            <input className={styles.input} name="unit_cost" placeholder="Cost for one" inputMode="decimal" required />
            <input className={styles.input} name="transport" placeholder="Transport and loading" inputMode="decimal" defaultValue="0" required />
            <input className={styles.input} name="paid" placeholder="Paid now, the rest stays on credit" inputMode="decimal" defaultValue="0" required />
            <select className={styles.select} name="tender" defaultValue="cash">
              <option value="cash">Cash</option>
              <option value="bank">Bank</option>
              <option value="pos">POS</option>
            </select>
            <select className={styles.select} name="supplier_id" defaultValue="">
              <option value="">No supplier</option>
              {(suppliers.data?.data ?? []).map((supplier) => <option key={supplier.id} value={supplier.id}>{supplier.name}</option>)}
            </select>
            <input className={styles.input} name="entry_date" type="date" defaultValue={today()} required />
            <button className={styles.button} type="submit">Record purchase</button>
          </form>
        ) : null}

        {access.purchases ? (
          <form className={styles.card} onSubmit={async (event) => {
            event.preventDefault()
            const form = new FormData(event.currentTarget)
            try {
              await save('/supplier-payments', {
                branch_id: branchId,
                supplier_id: Number(form.get('supplier_id')),
                entry_date: today(),
                amount: String(form.get('amount') ?? ''),
                tender: String(form.get('tender') ?? 'cash'),
              }, ['payables'])
              setNotice('Supplier payment saved.')
            } catch (caught) {
              setError(caught instanceof ApiError ? caught.message : 'That did not save.')
            }
          }}>
            <h2>Pay a supplier</h2>
            <select className={styles.select} name="supplier_id" required defaultValue="">
              <option value="" disabled>Supplier</option>
              {(suppliers.data?.data ?? []).map((supplier) => <option key={supplier.id} value={supplier.id}>{supplier.name}</option>)}
            </select>
            <input className={styles.input} name="amount" placeholder="Amount" inputMode="decimal" required />
            <select className={styles.select} name="tender" defaultValue="cash">
              <option value="cash">Cash</option>
              <option value="bank">Bank</option>
              <option value="pos">POS</option>
            </select>
            <button className={styles.button} type="submit">Record payment</button>
          </form>
        ) : null}

        {access.stock ? (
          <form className={styles.card} onSubmit={async (event) => {
            event.preventDefault()
            const form = new FormData(event.currentTarget)
            try {
              await save('/stocktakes', {
                branch_id: branchId,
                product_id: Number(form.get('product_id')),
                entry_date: today(),
                counted: String(form.get('counted') ?? ''),
              }, ['profit', 'low-stock'])
              setNotice('Stock count saved.')
            } catch (caught) {
              setError(caught instanceof ApiError ? caught.message : 'That did not save.')
            }
          }}>
            <h2>Stock count</h2>
            <select className={styles.select} name="product_id" required defaultValue="">
              <option value="" disabled>Product</option>
              {(products.data?.data ?? []).map((product) => <option key={product.id} value={product.id}>{product.name}</option>)}
            </select>
            <input className={styles.input} name="counted" placeholder="Quantity on the shelf" inputMode="decimal" required />
            <button className={styles.button} type="submit">Save count</button>
            <h2>Running low</h2>
            {(low.data?.data ?? []).length === 0 ? <p>Nothing is at the warning level.</p> : low.data?.data.map((item) => (
              <p key={item.id}>{item.name} · {item.quantity} left · warn at {item.reorder_level}</p>
            ))}
          </form>
        ) : null}

        {access.returns ? (
          <form className={styles.card} onSubmit={async (event) => {
            event.preventDefault()
            const form = new FormData(event.currentTarget)
            try {
              await save('/sale-returns', {
                sale_id: Number(form.get('sale_id')),
                product_id: Number(form.get('product_id')),
                entry_date: today(),
                quantity: String(form.get('quantity') ?? ''),
                tender: String(form.get('tender') ?? 'cash'),
              }, ['profit', 'payables', 'low-stock'])
              setNotice('Return saved.')
            } catch (caught) {
              setError(caught instanceof ApiError ? caught.message : 'That did not save.')
            }
          }}>
            <h2>Sale return</h2>
            <input className={styles.input} name="sale_id" placeholder="Sale number" inputMode="numeric" required />
            <select className={styles.select} name="product_id" required defaultValue="">
              <option value="" disabled>Product</option>
              {(products.data?.data ?? []).map((product) => <option key={product.id} value={product.id}>{product.name}</option>)}
            </select>
            <input className={styles.input} name="quantity" placeholder="Quantity returned" inputMode="decimal" required />
            <select className={styles.select} name="tender" defaultValue="cash">
              <option value="cash">Refund cash</option>
              <option value="bank">Refund bank</option>
              <option value="pos">Refund POS</option>
              <option value="credit">Reduce what the customer owes</option>
            </select>
            <button className={styles.button} type="submit">Record return</button>
            <button className={styles.secondary} type="button" onClick={(event) => {
              const saleId = new FormData(event.currentTarget.form!).get('sale_id')
              if (saleId) openPdf(`/sales/${saleId}/receipt`).catch(() => setError('The document could not be opened.'))
            }}>Open receipt or invoice</button>
          </form>
        ) : null}
      </section>
    </main>
  )
}
