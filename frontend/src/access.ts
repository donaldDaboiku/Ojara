export type AdminAccess = {
  edit: boolean
  members: boolean
  audit: boolean
  trialBalance: boolean
}

export type BooksAccess = {
  products: boolean
  customers: boolean
  sales: boolean
  payments: boolean
  expenses: boolean
  books: boolean
  opening: boolean
}

export type StockAccess = {
  suppliers: boolean
  purchases: boolean
  stock: boolean
  returns: boolean
  reports: boolean
}

export function assistantAccess(role: string | null | undefined): boolean {
  return role === 'Owner' || role === 'Administrator' || role === 'Manager' || role === 'Accountant'
}

export function stockAccess(role: string | null | undefined): StockAccess {
  const all = role === 'Owner' || role === 'Administrator'

  return {
    suppliers: all || role === 'Manager' || role === 'Storekeeper',
    purchases: all || role === 'Manager' || role === 'Storekeeper',
    stock: all || role === 'Manager' || role === 'Storekeeper',
    returns: all || role === 'Manager' || role === 'Cashier',
    reports: all || role === 'Manager' || role === 'Accountant',
  }
}

export function booksAccess(role: string | null | undefined): BooksAccess {
  const all = role === 'Owner' || role === 'Administrator'

  return {
    products: all || role === 'Manager' || role === 'Storekeeper',
    customers: all || role === 'Manager' || role === 'Cashier',
    sales: all || role === 'Manager' || role === 'Cashier',
    payments: all || role === 'Manager' || role === 'Cashier',
    expenses: all || role === 'Manager' || role === 'Accountant',
    books: all || role === 'Manager' || role === 'Accountant',
    opening: all || role === 'Accountant',
  }
}

export function adminAccess(role: string | null | undefined): AdminAccess {
  const edit = role === 'Owner' || role === 'Administrator'
  const books = edit || role === 'Accountant'

  return {
    edit,
    members: edit,
    audit: books,
    trialBalance: books,
  }
}
