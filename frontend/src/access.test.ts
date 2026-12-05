import { describe, expect, it } from 'vitest'
import { adminAccess, assistantAccess, booksAccess, stockAccess } from './access.ts'

describe('admin role gate', () => {
  it('lets the owner edit and keeps the cashier out of books and roles', () => {
    expect(adminAccess('Owner')).toEqual({ edit: true, members: true, audit: true, trialBalance: true })
    expect(adminAccess('Administrator').edit).toBe(true)
    expect(adminAccess('Accountant')).toEqual({ edit: false, members: false, audit: true, trialBalance: true })
    expect(adminAccess('Manager')).toEqual({ edit: false, members: false, audit: false, trialBalance: false })
    expect(adminAccess('Cashier').members).toBe(false)
    expect(adminAccess('Storekeeper').trialBalance).toBe(false)
    expect(booksAccess('Cashier')).toMatchObject({ sales: true, expenses: false, products: false })
    expect(booksAccess('Storekeeper')).toMatchObject({ products: true, sales: false })
    expect(booksAccess('Accountant')).toMatchObject({ opening: true, sales: false, books: true })
    expect(booksAccess('Manager').opening).toBe(false)
    expect(stockAccess('Storekeeper')).toMatchObject({ purchases: true, returns: false })
    expect(stockAccess('Cashier')).toMatchObject({ returns: true, purchases: false })
    expect(stockAccess('Accountant').reports).toBe(true)
    expect(assistantAccess('Accountant')).toBe(true)
    expect(assistantAccess('Cashier')).toBe(false)
  })
})
