import { render, screen, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { beforeAll, describe, expect, it } from 'vitest'
import LegalPage from '../../features/legal/LegalPage'
import { legalDocuments, privacyPolicy, termsOfService } from '../../features/legal/legal-content'

const open = (path: string) => render(<MemoryRouter initialEntries={[path]}><LegalPage /></MemoryRouter>)

describe('Terms and Privacy Policy', () => {
  beforeAll(() => { window.scrollTo = () => undefined })

  it.each(legalDocuments.map((document) => [document.title, document] as const))('%s shows its own date, not a shared one', (_, document) => {
    const { container } = open(document.path)
    expect(container.querySelector('.legal-meta time')).toHaveAttribute('dateTime', document.updated)
  })

  it('names every company that handles personal data for AYOS', () => {
    open(privacyPolicy.path)
    const sharing = within(document.getElementById('sharing')!)
    for (const company of ['Hostinger', 'Backblaze', 'Resend', 'ImprovMX', 'PayMongo', 'Google', 'Have I Been Pwned']) {
      expect(sharing.getByText(new RegExp(`^${company}`))).toBeInTheDocument()
    }
  })

  it('has a refund section in the Terms and lists the "stay signed in" cookie', () => {
    open(termsOfService.path)
    expect(screen.getByRole('heading', { name: 'Refunds' })).toBeInTheDocument()
    open(privacyPolicy.path)
    expect(within(document.getElementById('cookies')!).getByText(/keeps you signed in/)).toBeInTheDocument()
  })
})
