import { statSync } from 'node:fs'
import { join } from 'node:path'
import { render } from '@testing-library/react'
import { createElement } from 'react'
import { MemoryRouter } from 'react-router-dom'
import { expect, it } from 'vitest'
import Brand from '../components/common/Brand'

// The logo is on every page. It was a 642 KB picture shown about 150 pixels wide, and loaded slowly on mobile data.
it('loads a small logo file', () => {
  const { container } = render(createElement(MemoryRouter, null, createElement(Brand)))
  const file = container.querySelector('img').getAttribute('src')

  expect(statSync(join('public', file)).size).toBeLessThan(40_000)
})
