import { fireEvent, render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { AuthProvider } from '../../lib/auth/AuthProvider'
import ForgotPasswordPage from '../../pages/ForgotPasswordPage'
import SignupPage from '../../pages/SignupPage'
import VerifyEmailPage from '../../pages/VerifyEmailPage'
import { fakeServer } from '../fake-server'

// The real reCAPTCHA loads Google's script; this stand-in is a button that "solves" it.
vi.mock('react-google-recaptcha', async () => {
  const { forwardRef, useImperativeHandle } = await import('react')
  return {
    default: forwardRef<{ reset: () => void }, { onChange: (token: string | null) => void }>(function FakeCaptcha({ onChange }, ref) {
      useImperativeHandle(ref, () => ({ reset: () => undefined }))
      return <button type="button" onClick={() => onChange('test-captcha')}>I’m not a robot</button>
    }),
  }
})
vi.mock('../../lib/realtime/live-chat', () => ({ connectLiveChat: vi.fn(), disconnectLiveChat: vi.fn() }))

const signedOut = { 'GET /api/user': () => ({ status: 401, body: { message: 'Unauthenticated.' } }) }

function open(path: string) {
  render(<AuthProvider><MemoryRouter initialEntries={[path]}><Routes>
    <Route path="/signup" element={<SignupPage />} />
    <Route path="/verify-email" element={<VerifyEmailPage />} />
    <Route path="/forgot-password" element={<ForgotPasswordPage />} />
    <Route path="/login" element={<h1>Sign in page</h1>} />
  </Routes></MemoryRouter></AuthProvider>)
}

async function signUp() {
  await userEvent.type(await screen.findByLabelText('Full name'), 'Lea Santos')
  await userEvent.type(screen.getByLabelText('Email address'), 'lea@example.test')
  await userEvent.type(screen.getByLabelText('Mobile number'), '+639171234567')
  await userEvent.type(screen.getByLabelText('Password'), 'correct-horse-battery')
  await userEvent.type(screen.getByLabelText('Confirm password'), 'correct-horse-battery')
  await userEvent.click(screen.getByRole('checkbox'))
  await userEvent.click(screen.getByRole('button', { name: 'I’m not a robot' }))
  await userEvent.click(screen.getByRole('button', { name: /^Create account/ }))
}

describe('Creating an account', () => {
  beforeEach(() => vi.stubEnv('VITE_RECAPTCHA_SITE_KEY', 'test-site-key'))

  it('shows "check your inbox" with the hidden email and a way to sign in, without being signed in', async () => {
    fakeServer({ ...signedOut, 'POST /register': () => ({ status: 201, body: { message: 'Check your inbox.' } }) })
    open('/signup')
    await signUp()

    expect(await screen.findByRole('heading', { name: 'Check your inbox.' })).toBeInTheDocument()
    expect(screen.getByText('l••@example.test')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Sign in to get a new link' })).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /Resend/ })).not.toBeInTheDocument()
  })

  it('has a field only bots see: hidden, out of the tab order, and sent to the server', async () => {
    const server = fakeServer({ ...signedOut, 'POST /register': () => ({ status: 201, body: { message: 'Check your inbox.' } }) })
    open('/signup')
    await screen.findByLabelText('Full name')
    const trap = document.querySelector<HTMLInputElement>('input[name="extra_details"]')!
    expect(trap).toHaveAttribute('tabindex', '-1')
    expect(trap).toHaveAttribute('autocomplete', 'off')
    expect(trap.closest('[aria-hidden="true"]')).not.toBeNull()

    fireEvent.change(trap, { target: { value: 'https://spam.example' } })
    await signUp()
    await screen.findByRole('heading', { name: 'Check your inbox.' })
    expect(server.sent('POST', '/register')[0].body).toMatchObject({ extra_details: 'https://spam.example' })
  })
})

describe('Asking for a reset link', () => {
  it('says so when the CAPTCHA is refused instead of promising an email', async () => {
    vi.stubEnv('VITE_RECAPTCHA_SITE_KEY', 'test-site-key')
    fakeServer({ ...signedOut, 'POST /forgot-password': () => ({ status: 422, body: { message: 'x', errors: { captcha: ['CAPTCHA verification failed. Please try again.'] } } }) })
    open('/forgot-password')
    await userEvent.type(await screen.findByLabelText('Email address'), 'lea@example.test')
    await userEvent.click(screen.getByRole('button', { name: 'I’m not a robot' }))
    await userEvent.click(screen.getByRole('button', { name: /Send reset link/ }))

    expect((await screen.findAllByText('CAPTCHA verification failed. Please try again.')).length).toBeGreaterThan(0)
    expect(screen.queryByText(/we’ll send a password reset link shortly/)).not.toBeInTheDocument()
  })
})
