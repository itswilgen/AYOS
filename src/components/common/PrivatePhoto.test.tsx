import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { backendUrl } from '../../lib/api/client'
import PrivatePhoto from './PrivatePhoto'

const SRC = backendUrl('/api/provider/requests/16/photos/5')
const tab = { opener: {} as unknown, document: { title: '', body: { textContent: '' } }, location: { href: '' }, close: vi.fn() }

beforeEach(() => {
  tab.location.href = ''
  tab.close.mockClear()
  vi.spyOn(window, 'open').mockReturnValue(tab as unknown as Window)
  URL.createObjectURL = vi.fn(() => 'blob:ayos/photo')
  URL.revokeObjectURL = vi.fn()
})

describe('A private photo (customer request, chat)', () => {
  it('opens through the signed-in session, not as a bare link the API answers with "Unauthenticated"', async () => {
    const fetchMock = vi.fn(async () => new Response('jpeg', { headers: { 'Content-Type': 'image/jpeg' } }))
    vi.stubGlobal('fetch', fetchMock)
    render(<PrivatePhoto src={SRC} alt="Sample reference for Plumbing" />)
    expect(screen.queryByRole('link')).not.toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: /Sample reference for Plumbing/ }))

    const [url, init] = fetchMock.mock.calls[0] as unknown as [string, RequestInit]
    expect(url).toBe(SRC)
    expect(init.credentials).toBe('include')
    await expect.poll(() => tab.location.href).toBe('blob:ayos/photo')
  })

  it('closes the tab and says so when the session has ended', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => new Response('{"message":"Unauthenticated."}', { status: 401 })))
    render(<PrivatePhoto src={SRC} alt="Photo they sent" />)

    await userEvent.click(screen.getByRole('button', { name: /Photo they sent/ }))

    expect(await screen.findByRole('alert')).toHaveTextContent('Your session ended. Sign in again, then open the file.')
    expect(tab.close).toHaveBeenCalled()
  })
})
