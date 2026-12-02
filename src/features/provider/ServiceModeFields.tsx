import { Link } from 'react-router-dom'
import type { ServiceModes } from '../../types/marketplace'
import '../../components/common/service-modes.css'

type Props = { value: ServiceModes; onChange: (value: ServiceModes) => void; hasShop: boolean }

/** "How do you do this service?" At least one option; a shop visit needs a shop address first. */
export default function ServiceModeFields({ value, onChange, hasShop }: Props) {
  return <fieldset className="mode-choice">
    <legend>How do you do this service?</legend>
    <label><input type="checkbox" checked={value.home} onChange={(event) => onChange({ ...value, home: event.target.checked })} /><span>Home service<small>You go to the client</small></span></label>
    <label><input type="checkbox" checked={value.shop} disabled={!hasShop} onChange={(event) => onChange({ ...value, shop: event.target.checked })} /><span>Visit my shop<small>The client comes to you</small></span></label>
    {!hasShop && <p className="mode-choice-note"><Link to="/provider/profile#shop">Add your shop address</Link> to offer shop visits.</p>}
    {!value.home && !value.shop && <p className="mode-choice-note is-warning" role="alert">Choose at least one.</p>}
  </fieldset>
}
