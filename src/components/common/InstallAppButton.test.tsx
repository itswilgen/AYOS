import { act, render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { expect, it, vi } from 'vitest'
import InstallAppButton from './InstallAppButton'

it('opens the browser’s own install box with one tap, without showing steps', async () => {
  const showSteps = vi.fn()
  HTMLDialogElement.prototype.showModal = showSteps
  const prompt = vi.fn().mockResolvedValue(undefined)
  render(<InstallAppButton />)

  // Chrome, Edge and other Android browsers send this when AYOS can be installed.
  act(() => {
    window.dispatchEvent(Object.assign(new Event('beforeinstallprompt'), { prompt, userChoice: Promise.resolve({ outcome: 'accepted' }) }))
  })
  await userEvent.click(screen.getByRole('button', { name: 'Install app' }))

  expect(prompt).toHaveBeenCalledOnce()
  expect(showSteps).not.toHaveBeenCalled()
})
