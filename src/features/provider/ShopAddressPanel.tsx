import { useEffect, useState, type FormEvent } from 'react'
import { ShieldCheck } from 'lucide-react'
import { providerWorkspaceService } from '../../services/provider.service'
import { useProviderWorkspace } from './provider-context'

/** The provider's shop, for services done there. One address for all of them. */
export default function ShopAddressPanel() {
  const { data, busy, run } = useProviderWorkspace()
  const shop = data.profile.shop
  const [options, setOptions] = useState<{ region: string; province: string; cities: string[] }[]>([])
  const [optionsError, setOptionsError] = useState(false)
  const [region, setRegion] = useState(shop?.region ?? '')
  const [province, setProvince] = useState(shop?.province ?? '')
  const [city, setCity] = useState(shop?.city ?? '')
  const [barangay, setBarangay] = useState(shop?.barangay ?? '')
  const [barangays, setBarangays] = useState<string[]>([])
  const [addressLine, setAddressLine] = useState(shop?.addressLine ?? '')
  useEffect(() => { let active = true; void providerWorkspaceService.getAreaOptions().then((items) => { if (active) setOptions(items) }).catch(() => { if (active) setOptionsError(true) }); return () => { active = false } }, [])
  useEffect(() => { if (!city) return; let active = true; void providerWorkspaceService.getAreaBarangays(region, province, city).then((items) => { if (active) setBarangays(items) }).catch(() => { if (active) setBarangays([]) }); return () => { active = false } }, [region, province, city])
  const cities = options.find((item) => item.region === region && item.province === province)?.cities ?? []
  /** Keeps the saved value selectable while the lists are still loading. */
  const withSaved = (items: string[], saved: string) => saved && !items.includes(saved) ? [saved, ...items] : items
  const save = (event: FormEvent) => { event.preventDefault(); void run(() => providerWorkspaceService.saveShop({ region, province, city, barangay, addressLine }), 'Shop address saved.') }

  return <section className="provider-panel provider-shop-panel" id="shop">
    <div className="provider-panel-head"><h2>Shop address</h2></div>
    <p className="provider-muted">Only for services you do at your shop. Turn on “Visit my shop” for each one in My Services.</p>
    <form className="provider-form provider-shop-form" onSubmit={save}>
      <label>Region<select required value={region} onChange={(event) => { setRegion(event.target.value); setProvince(options.find((item) => item.region === event.target.value)?.province ?? ''); setCity(''); setBarangay('') }}><option value="">Choose a region</option>{withSaved(Array.from(new Set(options.map((item) => item.region))), region).map((item) => <option key={item} value={item}>{item}</option>)}</select></label>
      <label>Province<select value={province} onChange={(event) => { setProvince(event.target.value); setCity(''); setBarangay('') }}><option value="">No province</option>{withSaved(options.filter((item) => item.region === region && item.province).map((item) => item.province), province).map((item) => <option key={item} value={item}>{item}</option>)}</select></label>
      <label>City or municipality<select required value={city} onChange={(event) => { setCity(event.target.value); setBarangay('') }}><option value="">Choose a city</option>{withSaved(cities, city).map((item) => <option key={item} value={item}>{item}</option>)}</select></label>
      <label>Barangay<select required value={barangay} onChange={(event) => setBarangay(event.target.value)}><option value="">Choose a barangay</option>{withSaved(city ? barangays : [], barangay).map((item) => <option key={item} value={item}>{item}</option>)}</select></label>
      <label className="is-wide">House number, street or building<input required minLength={3} maxLength={255} autoComplete="off" value={addressLine} onChange={(event) => setAddressLine(event.target.value)} /></label>
      {optionsError && <p className="provider-inline-warning">Location options could not load. Try again later.</p>}
      <button className="provider-button provider-button-primary" type="submit" disabled={busy || !barangay || optionsError}>Save shop address</button>
    </form>
    <p className="provider-privacy-note"><ShieldCheck size={16} /> Everyone sees only the barangay and city. A client sees the exact address after you accept their shop visit.</p>
  </section>
}
