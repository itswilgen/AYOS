import { act, render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import AdminPage from '../../features/admin/AdminPage'
import { AuthProvider } from '../../lib/auth/AuthProvider'
import type { AccountSignal } from '../../lib/realtime/live-chat'
import { fakeServer } from '../fake-server'
import { user } from '../fixtures'

// Stands in for the live server: `signal()` is what arrives over the socket.
const live = vi.hoisted(() => ({ listeners: new Set<(signal: AccountSignal) => void>() }))
vi.mock('../../lib/realtime/live-chat', () => ({
  connectLiveChat: vi.fn(), disconnectLiveChat: vi.fn(), isLiveConnected: () => true, useLiveConnected: () => true,
  onConnectionChange: () => () => {}, onConversationSignal: () => () => {},
  onAccountSignal: (listener: (signal: AccountSignal) => void) => { live.listeners.add(listener); return () => { live.listeners.delete(listener) } },
}))
const signal = (kind: AccountSignal['kind']) => act(async () => { live.listeners.forEach((listener) => listener({ kind })) })

beforeEach(() => live.listeners.clear())

const allPermissions = ['dashboard.view', 'providers.review', 'users.view', 'requests.view', 'categories.manage', 'locations.manage', 'reviews.view', 'reports.manage', 'disputes.manage', 'payments.manage', 'audit.view', 'security.view']
const emptyPage = { body: { data: [], current_page: 1, last_page: 1, total: 0 } }

function openAdmin(alerts: Record<string, number>, page = '/admin/categories', permissions = allPermissions) {
  const state = { alerts: { ...alerts } }
  const server = fakeServer({
    'GET /api/user': { body: user({ admin_access: true }) },
    'GET /api/admin/access-check': { body: { access: 'allowed', permissions } },
    'GET /api/admin/alerts': () => ({ body: { data: state.alerts } }),
    'GET /api/admin/categories': { body: { data: [] } },
    'GET /api/admin/users': emptyPage,
    'GET /api/admin/disputes': emptyPage,
    'POST /api/admin/alerts/users/seen': () => { state.alerts.users = 0; return { status: 204 } },
  })
  render(<AuthProvider><MemoryRouter initialEntries={[page]}><AdminPage /></MemoryRouter></AuthProvider>)
  return { server, state }
}

const group = (name: string) => screen.getByRole('group', { name })

describe('Live alerts in the admin menu', () => {
  it('shows work waiting and new records beside each section, and marks the group', async () => {
    openAdmin({ applications: 2, users: 3, requests: 0, reviews: 0, reports: 0, disputes: 1, payments: 0, audit: 0, security: 0 })

    expect(await screen.findByRole('link', { name: 'Provider applications, 2 waiting' })).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Users, 3 new' })).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Disputes, 1 waiting' })).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Service requests' })).toBeInTheDocument()

    expect(group('Operations')).toHaveAttribute('data-alert', 'true')
    expect(group('Trust & payments')).toHaveAttribute('data-alert', 'true')
    expect(group('Marketplace')).toHaveAttribute('data-alert', 'false')
    expect(group('Platform')).toHaveAttribute('data-alert', 'false')
    expect(screen.getByRole('button', { name: 'Open menu' })).toHaveAttribute('data-alert', 'true')
  })

  it('updates without a reload when something new comes in', async () => {
    const { state } = openAdmin({ audit: 0, security: 0 })
    expect(await screen.findByRole('link', { name: 'Audit logs' })).toBeInTheDocument()
    expect(group('Platform')).toHaveAttribute('data-alert', 'false')

    state.alerts = { audit: 4, security: 1 }
    await signal('admin')

    expect(await screen.findByRole('link', { name: 'Audit logs, 4 new' })).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Admin security, 1 new' })).toBeInTheDocument()
    expect(group('Platform')).toHaveAttribute('data-alert', 'true')
  })

  it('clears new records once the admin opens that section', async () => {
    const { server } = openAdmin({ users: 3 })
    await userEvent.click(await screen.findByRole('link', { name: 'Users, 3 new' }))

    await expect.poll(() => server.sent('POST', '/api/admin/alerts/users/seen').length).toBe(1)
    expect(await screen.findByRole('link', { name: 'Users' })).toBeInTheDocument()
    expect(within(group('Operations')).queryByText('3')).not.toBeInTheDocument()
  })

  it('keeps work waiting after the admin opens it, until it is handled', async () => {
    const { server } = openAdmin({ disputes: 1 })
    await userEvent.click(await screen.findByRole('link', { name: 'Disputes, 1 waiting' }))
    await expect.poll(() => server.sent('GET', '/api/admin/disputes').length).toBeGreaterThan(0)

    expect(server.calls.filter((call) => call.path.endsWith('/seen'))).toHaveLength(0)
    expect(screen.getByRole('link', { name: 'Disputes, 1 waiting' })).toBeInTheDocument()
  })
})
