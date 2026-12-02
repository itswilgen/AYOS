import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { describe, expect, it } from 'vitest'
import { ProviderNotifications, ProviderServices } from '../../features/provider/ProviderPages'
import ProviderLayout from '../../features/provider/ProviderLayout'
import MyRequestsPage from '../../features/services/MyRequestsPage'
import { AuthProvider } from '../../lib/auth/AuthProvider'
import { fakeServer } from '../fake-server'
import { request, user } from '../fixtures'

const shop = { region: 'Region VII', province: 'Negros Oriental', city: 'Tanjay City', barangay: 'Barangay IX', addressLine: '26 Jesus Street', area: 'Barangay IX, Tanjay City' }
const service = { id: '5', category: 'Phone repair', description: 'Screens', startingPrice: null, active: true, homeService: true, shopVisit: false, cover: null }
const workspace = (overrides: object = {}) => ({
  approved: true, applicationStatus: 'approved', applicationNote: null, acceptingRequests: true, requests: [], jobs: [], services: [service], areas: [], reviews: [],
  profile: { displayName: 'Jun', bio: '', yearsExperience: 1, photo: null, verified: false, portfolio: [], shop }, access: { kind: 'trial', successfulClients: 0, limit: 20 }, notifications: [], ...overrides,
})

function open(page: 'services' | 'notifications', data: object) {
  const server = fakeServer({
    'GET /api/user': { body: user() }, 'GET /api/provider/workspace': { body: data }, 'GET /api/service-categories': { body: { data: [{ id: 1, name: 'Phone repair' }] } },
    'PUT /api/provider/services/5': { body: data }, 'POST /api/provider/notifications/9/read': { body: data },
  })
  render(<AuthProvider><MemoryRouter initialEntries={[`/provider/${page}`]}><Routes><Route path="/provider" element={<ProviderLayout />}>
    <Route path="services" element={<ProviderServices />} /><Route path="notifications" element={<ProviderNotifications />} />
  </Route></Routes></MemoryRouter></AuthProvider>)
  return server
}

describe('The provider sets where each service is done', () => {
  it('saves both options from Edit service', async () => {
    const server = open('services', workspace())
    await userEvent.click(await screen.findByRole('button', { name: /Edit · Add cover/ }))
    const edit = within(screen.getByRole('heading', { name: 'Edit service' }).closest('section')!)
    expect(edit.getByRole('checkbox', { name: /Home service/ })).toBeChecked()

    await userEvent.click(edit.getByRole('checkbox', { name: /Visit my shop/ }))
    await userEvent.click(edit.getByRole('button', { name: 'Save service' }))

    await expect.poll(() => server.sent('PUT', '/api/provider/services/5').length).toBe(1)
    expect(server.sent('PUT', '/api/provider/services/5')[0].body).toMatchObject({ homeService: true, shopVisit: true })
  })

  it('can’t be saved with neither option', async () => {
    open('services', workspace())
    await userEvent.click(await screen.findByRole('button', { name: /Edit · Add cover/ }))
    const edit = within(screen.getByRole('heading', { name: 'Edit service' }).closest('section')!)
    await userEvent.click(edit.getByRole('checkbox', { name: /Home service/ }))

    expect(edit.getByRole('button', { name: 'Save service' })).toBeDisabled()
    expect(edit.getByText('Choose at least one.')).toBeInTheDocument()
  })

  it('asks for the shop address first when there is none', async () => {
    open('services', workspace({ profile: { ...workspace().profile, shop: null } }))
    await userEvent.click(await screen.findByRole('button', { name: /Edit · Add cover/ }))
    const edit = within(screen.getByRole('heading', { name: 'Edit service' }).closest('section')!)

    expect(edit.getByRole('checkbox', { name: /Visit my shop/ })).toBeDisabled()
    expect(edit.getByRole('link', { name: /Add your shop address/ })).toHaveAttribute('href', '/provider/profile#shop')
  })
})

describe('The client’s request for a shop visit', () => {
  const openRequests = (overrides: object) => {
    fakeServer({ 'GET /api/customer/requests': { body: { data: [request({ ...overrides })] } } })
    render(<MemoryRouter><MyRequestsPage /></MemoryRouter>)
  }

  it('shows only the area while the provider hasn’t accepted', async () => {
    openRequests({ service_mode: 'shop', shop_area: 'Barangay IX, Tanjay City', shop_address: null })
    expect(await screen.findByText(/Barangay IX, Tanjay City/)).toBeInTheDocument()
    expect(screen.getByText(/exact address appears here once the provider accepts/i)).toBeInTheDocument()
  })

  it('shows the exact address after that', async () => {
    openRequests({ service_mode: 'shop', shop_area: 'Barangay IX, Tanjay City', shop_address: '26 Jesus Street, Barangay IX, Tanjay City', job_id: 3, job_status: 'scheduled' })
    expect(await screen.findByText('26 Jesus Street, Barangay IX, Tanjay City')).toBeInTheDocument()
    expect(screen.queryByText(/once the provider accepts/i)).not.toBeInTheDocument()
  })
})

describe('A notice with a link, on the provider page', () => {
  it('opens the notice, then the link is clickable on its own', async () => {
    open('notifications', workspace({ notifications: [{ id: '9', title: 'Survey', detail: 'Please answer: https://forms.gle/abc123', createdAt: '2026-12-02 01:00:00', read: true, href: '/provider/notifications', category: 'notice' }] }))
    const notice = await screen.findByRole('button', { name: /Survey/ })
    expect(screen.queryByRole('link', { name: 'https://forms.gle/abc123' })).not.toBeInTheDocument()

    await userEvent.click(notice)

    const link = screen.getByRole('link', { name: 'https://forms.gle/abc123' })
    expect(link.closest('button')).toBeNull() // a link inside a button can't be used with a keyboard
    expect(notice).toHaveAttribute('aria-expanded', 'true')
  })
})
