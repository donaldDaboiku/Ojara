import { describe, expect, it } from 'vitest'
import { formatNaira } from './formatNaira.ts'

describe('formatNaira', () => {
  it('rounds half up to kobo with integer arithmetic', () => {
    expect(formatNaira('10.5')).toBe('₦10.50')
    expect(formatNaira('10.125')).toBe('₦10.13')
    expect(formatNaira('10.124')).toBe('₦10.12')
    expect(formatNaira('0.005')).toBe('₦0.01')
    expect(formatNaira('1000')).toBe('₦1,000.00')
    expect(formatNaira('-1.235')).toBe('-₦1.24')
  })
})
