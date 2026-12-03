/* global document, getComputedStyle */
import { readFileSync } from 'node:fs'
import { render, screen } from '@testing-library/react'
import { createElement } from 'react'
import { MemoryRouter } from 'react-router-dom'
import { expect, it, onTestFinished } from 'vitest'
import SiteHeader from '../components/navigation/SiteHeader'

/** jsdom skips screen-size rules, so this applies the ones that style the phone menu as plain rules. */
function usePhoneMenuStyles() {
  const css = readFileSync('src/styles/global.css', 'utf8')
  const style = document.head.appendChild(document.createElement('style'))
  onTestFinished(() => style.remove())
  style.textContent = css
  const phoneRules = Array.from(style.sheet.cssRules)
    .filter((rule) => 'media' in rule && rule.cssText.includes('.mobile-nav-actions'))
    .flatMap((rule) => Array.from(rule.cssRules, (inner) => inner.cssText))
  expect(phoneRules.length).toBeGreaterThan(0)
  style.textContent = [css, ...phoneRules].join('\n')
}

// The menu's own link colours also reached this button: dark text (3.5:1) and a blue arrow (1.1:1) on orange.
it('shows the menu’s "Create an account" button in white, like the other orange buttons', () => {
  usePhoneMenuStyles()
  render(createElement(MemoryRouter, null, createElement(SiteHeader)))

  const button = screen.getByText('Create an account')
  const white = 'rgb(255, 255, 255)'

  expect(getComputedStyle(button).color).toBe(white)
  expect(getComputedStyle(button.querySelector('svg')).color).toBe(white)
})

it('slides the phone menu over 60% of the screen while the scrim fades in over 350ms', () => {
  usePhoneMenuStyles()
  const { container } = render(createElement(MemoryRouter, null, createElement(SiteHeader)))
  const menu = getComputedStyle(container.querySelector('.mobile-nav'))
  const scrim = getComputedStyle(container.querySelector('.mobile-nav-backdrop'))

  expect(menu.width).toBe('60%')
  expect(menu.transition).toMatch(/^transform 350ms/)
  expect(scrim.opacity).toBe('0')
  expect(scrim.transition).toMatch(/^opacity 350ms/)
})
