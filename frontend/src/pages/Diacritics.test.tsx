import { renderToStaticMarkup } from 'react-dom/server'
import { describe, expect, it } from 'vitest'
import Diacritics from './Diacritics.tsx'

describe('diacritics page', () => {
  it('renders the Yoruba letters used by the product name', () => {
    const html = renderToStaticMarkup(<Diacritics />)

    expect(html).toContain('ỌJÀRA')
    expect(html).toContain('Ọjà')
    expect(html).toContain('Ẹ')
    expect(html).toContain('À')
  })
})
