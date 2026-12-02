import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router-dom'
import { expect, it } from 'vitest'
import { fakeServer } from '../../test/fake-server'
import ServicesMenu from './ServicesMenu'

it('lists every service by name, without icons', async () => {
  fakeServer({
    'GET /api/service-categories': { body: { data: [{ id: 1, name: 'Plumbing', slug: 'plumbing', description: 'Leaks and fixtures' }, { id: 2, name: 'Aircon', slug: 'aircon', description: 'Cleaning' }] } },
    'GET /api/me/service-locations': { body: { data: [] } },
  })
  render(<MemoryRouter><ServicesMenu /></MemoryRouter>)

  await userEvent.click(screen.getByRole('button', { name: 'Services' }))

  const plumbing = await screen.findByRole('link', { name: /Plumbing/ })
  expect(within(plumbing).getByText('Leaks and fixtures')).toBeInTheDocument()
  expect(screen.getByRole('list').querySelector('svg')).toBeNull()
})
