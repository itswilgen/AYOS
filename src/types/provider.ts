import type { NotificationCategory } from '../lib/notifications/notification-tabs'
import type { CoverLayout } from './marketplace'
export type RequestStatus = 'new' | 'accepted' | 'declined'
export type JobStatus = 'accepted' | 'scheduled' | 'in_progress' | 'provider_finished' | 'completed' | 'cancelled'

export interface ProviderRequest {
  id: string
  service: string
  customerName: string
  approximateLocation: string
  preferredAt: string
  description: string
  notes: string
  photos: string[]
  createdAt: string
  status: RequestStatus
  serviceMode: 'home' | 'shop'
}

export interface ProviderJob {
  id: string
  requestId: string
  service: string
  customerName: string
  approximateLocation: string
  scheduledAt: string | null
  /** The client's address, or the provider's own shop for a shop visit. */
  address: string | null
  serviceMode: 'home' | 'shop'
  status: JobStatus
  /** An open request to move the visit, from either side. */
  reschedule: { requestedBy: 'customer' | 'provider'; proposedAt: string; reason: string | null } | null
}

export type CoverReviewStatus = 'pending' | 'approved' | 'rejected'
export interface ServiceCover extends CoverLayout { image: string; status: CoverReviewStatus; note: string | null }
export interface ProviderService { id: string; category: string; description: string; /** Price guide in whole pesos, null when it depends on the job. */ startingPrice: number | null; active: boolean; homeService: boolean; shopVisit: boolean; cover: ServiceCover | null }
export interface ProviderShop { region: string; province: string; city: string; barangay: string; addressLine: string; area: string }
/** `allCities`: the area covers every city in its province (or region, where there are no provinces); `city` is then empty. */
export interface ProviderServiceArea { id: string; region: string; province: string; city: string; barangay?: string; allCities?: boolean; active: boolean }
export interface ProviderReview { id: string; rating: number; comment: string; service: string; date: string; customerName: string }
export interface PortfolioItem { id: string; title: string; category: string; image: string }
export interface ProviderProfile {
  displayName: string
  bio: string
  yearsExperience: number
  photo: string | null
  verified: boolean
  portfolio: PortfolioItem[]
  shop: ProviderShop | null
}
export interface ProviderAccess {
  kind: 'trial' | 'lifetime'
  successfulClients: number
  limit: number
  activationFee: number | null
  paymentStatus?: 'pending' | 'confirmed' | 'rejected' | null
  paymentReference?: string | null
  paymentMethod?: 'manual' | 'paymongo' | null
  /** The admin's reason, only when the latest payment was rejected. */
  paymentNote?: string | null
  /** PayMongo is set up on the server and a fee is configured. */
  onlinePaymentsEnabled?: boolean
  activationPaymentsEnabled?: boolean
  activationPaymentInstructions?: string
}
export interface ProviderNotification { id: string; title: string; detail: string; createdAt: string; read: boolean; href: string; category: NotificationCategory }
export interface ProviderWorkspaceData {
  approved: boolean
  applicationStatus: 'none' | 'pending' | 'needs_changes' | 'approved' | 'rejected' | 'suspended'
  /** The admin's note on a rejected application or one that needs changes. */
  applicationNote: string | null
  acceptingRequests: boolean
  requests: ProviderRequest[]
  jobs: ProviderJob[]
  services: ProviderService[]
  areas: ProviderServiceArea[]
  reviews: ProviderReview[]
  profile: ProviderProfile
  access: ProviderAccess
  notifications: ProviderNotification[]
}
