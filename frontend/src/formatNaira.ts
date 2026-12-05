export function formatNaira(amount: string): string {
  if (!/^-?\d+(\.\d+)?$/.test(amount)) {
    throw new Error('Amount must be a decimal string.')
  }

  const negative = amount.startsWith('-')
  const [whole, fraction = ''] = (negative ? amount.slice(1) : amount).split('.')
  const padded = `${fraction}000`.slice(0, 3)
  const kobo = BigInt(whole) * 100n + BigInt(padded.slice(0, 2))
  const rounded = (padded[2] ?? '0') >= '5' ? kobo + 1n : kobo
  const text = rounded.toString().padStart(3, '0')
  const naira = text.slice(0, -2).replace(/\B(?=(\d{3})+(?!\d))/g, ',')
  const sign = negative && rounded !== 0n ? '-' : ''

  return `${sign}₦${naira}.${text.slice(-2)}`
}
