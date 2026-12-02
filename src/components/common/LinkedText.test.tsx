import { render, screen } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import LinkedText from './LinkedText'

describe('Links in a notice', () => {
  it('makes web links clickable in a new tab and keeps the rest as text', () => {
    const { container } = render(<LinkedText text={'Please answer our survey:\nhttps://forms.gle/abc123. Thank you (or see https://ayosofficial.com/help?a=1&b=2)!'} />)

    const links = screen.getAllByRole('link')
    expect(links.map((link) => link.getAttribute('href'))).toEqual(['https://forms.gle/abc123', 'https://ayosofficial.com/help?a=1&b=2'])
    links.forEach((link) => { expect(link).toHaveAttribute('target', '_blank'); expect(link).toHaveAttribute('rel', 'noopener noreferrer') })
    expect(container.textContent).toContain('abc123. Thank you (or see')
  })

  it.each(['blob:http://localhost:5180/189ba331', 'javascript:alert(1)', 'data:text/html,<b>x</b>', 'https://', 'forms.gle/abc'])('never turns %s into a link', (text) => {
    render(<LinkedText text={text} />)
    expect(screen.queryByRole('link')).not.toBeInTheDocument()
    expect(screen.getByText(text)).toBeInTheDocument()
  })
})
