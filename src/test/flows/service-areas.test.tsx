import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { describe, expect, it } from 'vitest'
import { ProviderAreas } from '../../features/provider/ProviderPages'
import ProviderLayout from '../../features/provider/ProviderLayout'
import { AuthProvider } from '../../lib/auth/AuthProvider'
import { fakeServer } from '../fake-server'
import { user } from '../fixtures'

const workspace = (areas: object[] = []) => ({
  approved: true, applicationStatus: 'approved', applicationNote: null, acceptingRequests: true, requests: [], jobs: [], services: [], areas, reviews: [],
  profile: { displayName: 'Jun', bio: '', yearsExperience: 1, photo: null, verified: false, portfolio: [], shop: null }, access: { kind: 'trial', successfulClients: 0, limit: 20 }, notifications: [],
})
const allOfNegros = { id: '7', region: 'Region VII', province: 'Negros Oriental', city: '', barangay: null, allCities: true, active: true }

function openAreas(areas: object[] = []) {
  const server = fakeServer({
    'GET /api/user': { body: user() },
    'GET /api/provider/workspace': { body: workspace(areas) },
    'GET /api/provider/area-options': { body: [
      { region: 'Region VII', province: 'Negros Oriental', cities: ['Dumaguete City', 'Tanjay City'] },
      { region: 'Region VII', province: '', cities: ['Cebu City'] },
    ] },
    'POST /api/provider/areas': { body: workspace([allOfNegros]) },
  })
  render(<AuthProvider><MemoryRouter initialEntries={['/provider/areas']}><Routes><Route path="/provider" element={<ProviderLayout />}>
    <Route path="areas" element={<ProviderAreas />} />
  </Route></Routes></MemoryRouter></AuthProvider>)
  return server
}

/** The region list shows at once, but its options arrive from the server a moment later: wait for them first. */
async function pickRegion(form: ReturnType<typeof within>) {
  await form.findByRole('option', { name: 'Region VII' })
  await userEvent.selectOptions(form.getByRole('combobox', { name: 'Region' }), 'Region VII')
}

describe('A provider covers every town in a province', () => {
  it('chooses “All cities and municipalities” and saves it as one area', async () => {
    const server = openAreas()
    const form = within((await screen.findByRole('heading', { name: 'Add service area' })).closest('section')!)
    await pickRegion(form)
    await userEvent.selectOptions(form.getByRole('combobox', { name: /Province/ }), 'Negros Oriental')
    await userEvent.selectOptions(form.getByRole('combobox', { name: 'City or municipality' }), 'All cities and municipalities')

    // A barangay doesn't apply to a whole province.
    expect(form.queryByRole('combobox', { name: /Barangay/ })).not.toBeInTheDocument()
    await userEvent.click(form.getByRole('button', { name: /Add area/ }))

    await expect.poll(() => server.sent('POST', '/api/provider/areas').length).toBe(1)
    expect(server.sent('POST', '/api/provider/areas')[0].body).toEqual({ region: 'Region VII', province: 'Negros Oriental', allCities: true })
    expect(await screen.findByText('All of Negros Oriental')).toBeInTheDocument()
  })

  it('doesn’t offer “All” for independent cities outside any province', async () => {
    openAreas()
    const form = within((await screen.findByRole('heading', { name: 'Add service area' })).closest('section')!)
    await pickRegion(form)
    await userEvent.selectOptions(form.getByRole('combobox', { name: /Province/ }), 'No province')

    const city = form.getByRole('combobox', { name: 'City or municipality' })
    expect(within(city).getByRole('option', { name: 'Cebu City' })).toBeInTheDocument()
    expect(within(city).queryByRole('option', { name: 'All cities and municipalities' })).not.toBeInTheDocument()
  })

  it('lists a province-wide area by its province', async () => {
    openAreas([allOfNegros])
    expect(await screen.findByText('All of Negros Oriental')).toBeInTheDocument()
    expect(screen.getByText(/Every city and municipality · Region VII/)).toBeInTheDocument()
  })
})
