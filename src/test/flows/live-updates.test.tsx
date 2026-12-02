import { act, render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import AuthenticatedHeader from '../../components/navigation/AuthenticatedHeader'
import AdminPage from '../../features/admin/AdminPage'
import ProviderLayout from '../../features/provider/ProviderLayout'
import { AuthProvider } from '../../lib/auth/AuthProvider'
import type { AccountSignal } from '../../lib/realtime/live-chat'
import { fakeServer } from '../fake-server'
import { user } from '../fixtures'

// Stands in for the live server: `signal()` is what arrives over the socket.
const live = vi.hoisted(() => ({ listeners: new Set<(signal: { kind: 'notifications' | 'covers' }) => void>() }))
vi.mock('../../lib/realtime/live-chat', () => ({
  connectLiveChat: vi.fn(), disconnectLiveChat: vi.fn(), isLiveConnected: () => true, useLiveConnected: () => true,
  onConnectionChange: () => () => {}, onConversationSignal: () => () => {},
  onAccountSignal: (listener: (signal: AccountSignal) => void) => { live.listeners.add(listener); return () => { live.listeners.delete(listener) } },
}))
const signal = (kind: AccountSignal['kind']) => act(async () => { live.listeners.forEach((listener) => listener({ kind })) })

beforeEach(() => live.listeners.clear())

const workspace = (overrides: object = {}) => ({
  approved: false, applicationStatus: 'pending', applicationNote: null, acceptingRequests: false, requests: [], jobs: [], services: [], areas: [], reviews: [],
  profile: { displayName: 'Jun', bio: '', yearsExperience: 0, photo: null, verified: false, portfolio: [] }, access: {}, notifications: [], ...overrides,
})

function openProvider(getWorkspace: () => object) {
  const server = fakeServer({ 'GET /api/user': { body: user() }, 'GET /api/provider/workspace': () => ({ body: getWorkspace() }) })
  render(<AuthProvider><MemoryRouter initialEntries={['/provider']}><Routes>
    <Route path="/provider" element={<ProviderLayout />}><Route index element={<p>Workspace home</p>} /></Route>
    <Route path="/provider/apply" element={<p>Application form</p>} />
  </Routes></MemoryRouter></AuthProvider>)
  return server
}

describe('A provider application’s result', () => {
  it.each(['rejected', 'needs_changes'])('shows the note from AYOS and a way to apply again (%s)', async (applicationStatus) => {
    openProvider(() => workspace({ applicationStatus, applicationNote: 'The ID photo is blurry.' }))

    expect(await screen.findByText(/The ID photo is blurry\./)).toBeInTheDocument()
    await userEvent.click(screen.getByRole('link', { name: /Apply again/ }))
    expect(screen.getByText('Application form')).toBeInTheDocument()
  })

  it('offers no second application while one is under review', async () => {
    openProvider(() => workspace())

    expect(await screen.findByRole('heading', { name: 'Application under review' })).toBeInTheDocument()
    expect(screen.queryByRole('link', { name: /Apply/ })).not.toBeInTheDocument()
  })

  it('reaches the customer bell without a reload', async () => {
    let notes: object[] = []
    fakeServer({ 'GET /api/user': { body: user() }, 'GET /api/customer/notifications': () => ({ body: { data: notes } }) })
    render(<AuthProvider><MemoryRouter><AuthenticatedHeader /></MemoryRouter></AuthProvider>)
    const bell = await screen.findByRole('button', { name: 'Notifications' })
    expect(screen.queryByLabelText('Unread notifications')).not.toBeInTheDocument()

    notes = [{ id: '9', title: 'Provider application not approved', description: 'Note from AYOS: The ID photo is blurry.', unread: true, href: '/provider', category: 'notice', createdAtLabel: '2026-12-03 01:00:00' }]
    await signal('notifications')

    expect(await screen.findByLabelText('Unread notifications')).toBeInTheDocument()
    await userEvent.click(bell)
    expect(screen.getByText('Note from AYOS: The ID photo is blurry.')).toBeInTheDocument()
  })
})

describe('A visit reminder', () => {
  it('marks the provider’s bell without a reload', async () => {
    let notifications: object[] = []
    openProvider(() => workspace({ approved: true, applicationStatus: 'approved', notifications }))
    expect((await screen.findAllByRole('link', { name: 'Notifications' })).length).toBeGreaterThan(0)
    expect(screen.queryByRole('link', { name: /unread/ })).not.toBeInTheDocument()

    notifications = [{ id: '1', title: 'Visit today', detail: 'Plumbing for Lea, today at 2:00 PM.', createdAt: '2026-12-04 23:00:00', read: false, href: '/provider/jobs/4', category: 'request' }]
    await signal('notifications')

    expect((await screen.findAllByRole('link', { name: /Notifications, 1 unread/ })).length).toBeGreaterThan(0)
    expect(screen.getByText('Workspace home')).toBeInTheDocument()
  })
})

describe('Covers waiting for review (admin)', () => {
  const listing = { id: 5, type: 'service', display_name: 'Jun Plumbing', owner_name: 'Jun', category: 'Plumbing', description: 'Leaks', active: true, is_visible: true, cover_status: 'pending', cover_image: '/c.jpg', created_at: '2026-12-01 00:00:00' }

  function openListings(permissions: string[]) {
    const state = { count: 0, rows: [] as object[] }
    const server = fakeServer({
      'GET /api/user': { body: user({ admin_access: true }) },
      'GET /api/admin/access-check': { body: { access: 'allowed', permissions } },
      'GET /api/admin/pending-covers': () => ({ body: { data: { count: state.count } } }),
      'GET /api/admin/listings': () => ({ body: { data: state.rows, current_page: 1, last_page: 1, total: state.rows.length } }),
    })
    render(<AuthProvider><MemoryRouter initialEntries={['/admin/listings']}><AdminPage /></MemoryRouter></AuthProvider>)
    return { server, state }
  }

  it('updates the number in the menu and the open list without a reload', async () => {
    const { state } = openListings(['listings.manage'])
    const menu = await screen.findByRole('link', { name: /Provider listings/ })
    expect(menu).toHaveAccessibleName('Provider listings')

    state.count = 1
    state.rows = [listing]
    await signal('covers')

    expect(await screen.findByRole('link', { name: 'Provider listings, 1 cover waiting for review' })).toBeInTheDocument()
    expect((await screen.findAllByText('Jun Plumbing')).length).toBeGreaterThan(0)

    state.count = 0
    await signal('covers')
    expect(await screen.findByRole('link', { name: 'Provider listings' })).toBeInTheDocument()
  })

  it('keeps the newer list when a slow first load answers after the live update', async () => {
    const { state } = openListings(['listings.manage'])
    await screen.findByRole('link', { name: /Provider listings/ })
    // The page's own first load is still waiting for its answer (an empty list) when the cover arrives.
    const answered = vi.mocked(fetch).getMockImplementation()!
    let release = () => {}
    const held = new Promise<void>((resolve) => { release = resolve })
    let first = true
    vi.mocked(fetch).mockImplementation(async (input, init) => {
      const reply = await answered(input, init)
      if (String(input).includes('/admin/listings') && first) { first = false; await held }
      return reply
    })
    await userEvent.type(await screen.findByRole('textbox', { name: /Search/ }), 'jun{Enter}')
    state.count = 1
    state.rows = [listing]
    await signal('covers')
    expect(await screen.findByRole('link', { name: /1 cover waiting/ })).toBeInTheDocument()
    await act(async () => { release(); await new Promise((resolve) => setTimeout(resolve, 50)) })

    expect((await screen.findAllByText('Jun Plumbing')).length).toBeGreaterThan(0)
  })

  it('never asks for the number when the admin’s role can’t review listings', async () => {
    const { server } = openListings(['dashboard.view'])
    await expect.poll(() => server.sent('GET', '/api/admin/access-check').length).toBeGreaterThan(0)
    await signal('covers')

    expect(server.sent('GET', '/api/admin/pending-covers')).toHaveLength(0)
  })
})
