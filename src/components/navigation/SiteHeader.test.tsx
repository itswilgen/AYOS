import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router-dom'
import { expect, it } from 'vitest'
import SiteHeader from './SiteHeader'

// Once the page is scrolled the header blurs what is behind it, and a blurred element traps `position: fixed`
// children inside itself. The phone menu inside it was cut to the header's height.
it('keeps the phone menu outside the header, so it can fill the screen after scrolling', async () => {
  render(<MemoryRouter><SiteHeader /></MemoryRouter>)

  await userEvent.click(screen.getByRole('button', { name: 'Open navigation menu' }))

  const menu = screen.getByRole('dialog', { name: 'Mobile navigation' })
  expect(menu).toBeVisible()
  expect(screen.getByRole('banner')).not.toContainElement(menu)
})

it('closes the phone menu with Escape and returns to the menu button', async () => {
  render(<MemoryRouter><SiteHeader /></MemoryRouter>)
  const open = screen.getByRole('button', { name: 'Open navigation menu' })

  await userEvent.click(open)
  await userEvent.keyboard('{Escape}')

  expect(open).toHaveAttribute('aria-expanded', 'false')
  expect(open).toHaveFocus()
})
