import { useEffect, useState } from 'react'
import { Link, useLocation, useNavigate, useSearchParams } from 'react-router-dom'
import { MailCheck } from 'lucide-react'
import Button from '../components/ui/Button'
import { authRequest } from '../lib/api/client'
import { useAuth } from '../lib/auth/useAuth'

function maskEmail(email: string): string {
  const [name, domain] = email.split('@')
  if (!name || !domain) return email
  return `${name.slice(0, 1)}${'•'.repeat(Math.max(2, Math.min(5, name.length - 1)))}@${domain}`
}

export default function VerifyEmailPage() {
  const [params] = useSearchParams()
  const [message, setMessage] = useState(params.get('invalid') === '1'
    ? 'That verification link is expired or invalid. Sign in to request a fresh one.' : '')
  const [busy, setBusy] = useState(false)
  const [cooldown, setCooldown] = useState(0)
  const { user, signOut, refreshUser } = useAuth()
  const navigate = useNavigate()
  // Straight after signing up, nobody is signed in; the sign-up page passes the email along.
  const signUpEmail: unknown = useLocation().state?.email
  const email = user?.email ?? (typeof signUpEmail === 'string' ? signUpEmail : '')

  useEffect(() => {
    if (params.get('verified') !== '1') return
    let active = true
    void refreshUser().then((current) => {
      if (!active) return
      if (!current) {
        setMessage('Your email is verified. Sign in to finish setting up your AYOS account.')
        return
      }
      if (!current.email_verified) {
        setMessage('We couldn’t confirm your email yet. Open the latest verification link, then try again.')
        return
      }
      navigate('/home', { replace: true })
    })
    return () => { active = false }
  }, [navigate, params, refreshUser])

  useEffect(() => {
    if (cooldown <= 0) return
    const timer = window.setTimeout(() => setCooldown(value => Math.max(0, value - 1)), 1000)
    return () => window.clearTimeout(timer)
  }, [cooldown])

  const resend = async () => {
    setBusy(true)
    try {
      await authRequest('/api/email/verification-notification', { method: 'POST', body: '{}' })
      setMessage('If your account still needs verification, we sent a fresh link.')
      setCooldown(60)
    } catch (error) { setMessage(error instanceof Error ? error.message : 'We couldn’t send the link. Please try again.') }
    finally { setBusy(false) }
  }
  const logout = async () => {
    await signOut()
    navigate('/login', { replace: true })
  }

  return <div className="auth-form-shell"><span className="auth-kicker">One small step</span><h1>Check your inbox.</h1><p className="auth-intro">{user ? 'We sent a verification link' : 'We sent an email'}{email && <> to <strong>{maskEmail(email)}</strong></>}. {user ? 'Open it to confirm your email before using AYOS.' : 'Open it to finish, then sign in to AYOS.'}</p>
    <div className="verify-email-mark"><MailCheck size={26} aria-hidden="true" /></div>
    {message && <p className="form-notice" role="status">{message}</p>}
    {user && !user.email_verified && <><Button className="form-submit" type="button" disabled={busy || cooldown > 0} onClick={resend}>{busy ? 'Sending…' : cooldown ? `Resend available in ${cooldown}s` : 'Resend verification email'}</Button><button className="quiet-link verify-signout" type="button" onClick={() => void logout()}>Sign out</button></>}
    <p className="auth-switch">{params.get('verified') === '1' ? <>Ready to continue? <Link to="/login" state={{ from: '/home' }}>Sign in</Link></> : user ? <>Need a different account? <Link to="/login">Sign in</Link></> : <>No email? <Link to="/login">Sign in to get a new link</Link></>}</p>
  </div>
}
