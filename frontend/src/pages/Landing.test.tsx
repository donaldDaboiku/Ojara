import { renderToStaticMarkup } from 'react-dom/server'
import { MemoryRouter } from 'react-router-dom'
import { describe, expect, it } from 'vitest'
import { copy } from '../copy.ts'
import Landing from './Landing.tsx'

describe('landing page', () => {
  it('shows the brand, the tagline, and the voice notice without prices', () => {
    const html = renderToStaticMarkup(
      <MemoryRouter>
        <Landing />
      </MemoryRouter>,
    )

    expect(html).toContain(copy.brand)
    expect(html).toContain(copy.parent)
    expect(html).toContain(copy.tagline)
    expect(html).toContain(copy.voice)
    expect(html).toContain(copy.createAccount)
    expect(html).not.toContain('₦')
  })
})
