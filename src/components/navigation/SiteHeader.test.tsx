import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router-dom'
import { expect, it, onTestFinished, vi } from 'vitest'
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

// The close button is still off screen when it gets the focus. A normal focus made the browser scroll it into view,
// so the menu jumped to its place instead of sliding in.
it('focuses the close button without scrolling, so the phone menu can slide in', async () => {
  const focus = vi.spyOn(HTMLElement.prototype, 'focus')
  onTestFinished(() => focus.mockRestore())
  render(<MemoryRouter><SiteHeader /></MemoryRouter>)

  await userEvent.click(screen.getByRole('button', { name: 'Open navigation menu' }))

  const close = within(screen.getByRole('dialog', { name: 'Mobile navigation' })).getByRole('button', { name: 'Close navigation menu' })
  expect(close).toHaveFocus()
  expect(focus.mock.calls[focus.mock.contexts.indexOf(close)]).toEqual([{ preventScroll: true }])
})
