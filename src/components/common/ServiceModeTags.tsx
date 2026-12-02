import { House, Store } from 'lucide-react'
import type { ServiceModes } from '../../types/marketplace'
import './service-modes.css'

/** Where a service is done, as clients see it: at their home, at the provider's shop (with its area), or both. */
export default function ServiceModeTags({ home, shop, shopArea }: ServiceModes & { shopArea?: string | null }) {
  return <span className="service-modes">
    {home && <span><House size={13} aria-hidden="true" /> Home service</span>}
    {shop && <span><Store size={13} aria-hidden="true" /> Visit my shop{shopArea && ` · ${shopArea}`}</span>}
  </span>
}
