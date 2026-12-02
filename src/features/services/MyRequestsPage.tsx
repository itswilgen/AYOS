import { useEffect, useState } from 'react'
import { Link, useLocation, useNavigate } from 'react-router-dom'
import { ArrowRight, LayoutGrid, Store } from 'lucide-react'
import Button from '../../components/ui/Button'
import { apiRequest } from '../../lib/api/client'
import { messagesService } from '../../services/messages.service'
import type { CustomerRequest } from '../../types/marketplace'
import StarRating from './StarRating'
import RescheduleBox from '../jobs/RescheduleBox'
import { visitTime, type RescheduleAnswer } from '../jobs/reschedule'
import '../provider/provider.css'
import { apiTime } from '../../lib/time/api-time'

/** The services grid on Home, scoped to the customer's saved city; the bottom nav's Services tab goes to the same place. */
const BROWSE_SERVICES = '/home#services'

export default function MyRequestsPage() {
  const navigate = useNavigate()
  const { hash } = useLocation()
  const [items, setItems] = useState<CustomerRequest[]>([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState<number | null>(null)
  const [reviewing, setReviewing] = useState<number | null>(null)
  const [rating, setRating] = useState(5)
  const [comment, setComment] = useState('')
  const [rescheduling, setRescheduling] = useState<number | null>(null)
  const load = async () => { try { const result = await apiRequest<{ data: CustomerRequest[] }>('/customer/requests'); setItems(result.data); setError('') } catch { setError('We couldn’t load your requests. Please try again.') } finally { setLoading(false) } }
  useEffect(() => { let active = true; void apiRequest<{ data: CustomerRequest[] }>('/customer/requests').then((result) => { if (active) setItems(result.data) }).catch(() => { if (active) setError('We couldn’t load your requests. Please try again.') }).finally(() => { if (active) setLoading(false) }); return () => { active = false } }, [])
  /* A to-do on Home links to one request (#request-12): bring it into view once the list has loaded. */
  useEffect(() => {
    if (loading || !hash.startsWith('#request-')) return
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches
    document.getElementById(hash.slice(1))?.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'center' })
  }, [loading, hash])
  const confirm = async (jobId: number) => { setBusy(jobId); setError(''); try { await apiRequest(`/customer/jobs/${jobId}/confirm`, { method: 'POST' }); await load() } catch (cause) { setError(cause instanceof Error ? cause.message : 'Could not confirm this job.') } finally { setBusy(null) } }
  const cancel = async (jobId: number) => { if (!window.confirm('Cancel this booked service?')) return; setBusy(jobId); setError(''); try { await apiRequest(`/customer/jobs/${jobId}/cancel`, { method: 'POST' }); await load() } catch (cause) { setError(cause instanceof Error ? cause.message : 'Could not cancel this job.') } finally { setBusy(null) } }
  const proposeTime = async (jobId: number, proposedAt: string, reason: string) => { setBusy(jobId); setError(''); try { await apiRequest(`/customer/jobs/${jobId}/reschedule`, { method: 'POST', body: JSON.stringify({ proposedAt, reason: reason || null }) }); setRescheduling(null); await load() } catch (cause) { setError(cause instanceof Error ? cause.message : 'Could not send the new time.') } finally { setBusy(null) } }
  const answerTime = async (jobId: number, answer: RescheduleAnswer) => { setBusy(jobId); setError(''); try { await apiRequest(`/customer/jobs/${jobId}/reschedule/${answer}`, { method: 'POST' }); await load() } catch (cause) { setError(cause instanceof Error ? cause.message : 'Could not save your answer.') } finally { setBusy(null) } }
  const review = async (jobId: number) => { setBusy(jobId); setError(''); try { await apiRequest(`/customer/jobs/${jobId}/review`, { method: 'POST', body: JSON.stringify({ rating, comment }) }); setReviewing(null); setComment(''); await load() } catch (cause) { setError(cause instanceof Error ? cause.message : 'Could not save your review.') } finally { setBusy(null) } }
  const message = async (item: CustomerRequest) => { setError(''); try { navigate(`/messages/${await messagesService.startWithProvider(String(item.provider_id))}`) } catch (cause) { setError(cause instanceof Error ? cause.message : 'We couldn’t open a conversation with this provider.') } }
  return <main className="app-page"><div className="search-results-heading requests-heading"><div><span className="home-eyebrow">YOUR SERVICE ACTIVITY</span><h1>My requests</h1><p>Follow your requests and confirm completed work here.</p></div>{/* Always reachable, so starting another request never means leaving through the nav. */}<Button href={BROWSE_SERVICES} className="requests-browse"><LayoutGrid size={17} aria-hidden="true" /> Browse services</Button></div>{error && <div className="app-load-error" role="alert">{error}<button type="button" onClick={() => void load()}>Try again</button></div>}{loading ? <p role="status">Loading requests…</p> : !items.length ? <section className="provider-panel requests-empty"><h2>No requests yet</h2><p>Pick a service, choose a provider near you, and send your first request. It will appear here so you can follow it.</p><Button href={BROWSE_SERVICES} className="requests-browse">Browse services <ArrowRight size={17} aria-hidden="true" /></Button></section> : <div className="provider-card-stack">{items.map((item) => <article className={`provider-request-card${hash === `#request-${item.id}` ? ' is-target' : ''}`} id={`request-${item.id}`} key={item.id}><div className="provider-request-card-top"><div><span className="provider-card-kicker">REQUEST #{item.id}</span><h2>{item.service}</h2></div><span className="provider-pill provider-pill-blue">{item.job_status?.replaceAll('_', ' ') ?? item.request_status}</span></div><p>{item.description}</p>{item.service_mode === 'shop' && <div className="request-shop"><Store size={17} aria-hidden="true" /><div><strong>Visit the shop</strong>{item.shop_address ? <span>{item.shop_address}</span> : <><span>{item.shop_area}</span>{!['declined', 'cancelled'].includes(item.request_status) && item.job_status !== 'cancelled' && <small>The exact address appears here once the provider accepts.</small>}</>}</div></div>}<div className="provider-card-meta"><span>Provider: <Link to={`/providers/${item.provider_id}`}>{item.provider_name}</Link></span>{item.scheduled_at && ['scheduled', 'in_progress'].includes(item.job_status ?? '') ? <span>Visit: <strong>{visitTime(item.scheduled_at)}</strong></span> : <span>Preferred: {apiTime(item.preferred_at).toLocaleString('en-PH')}</span>}</div><div className="request-card-actions"><button type="button" className="provider-button" onClick={() => void message(item)}>Message provider</button>{item.job_status === 'provider_finished' && item.job_id && <button type="button" className="provider-button provider-button-primary" disabled={busy === item.job_id} onClick={() => void confirm(item.job_id!)}>Confirm completed work</button>}{['accepted', 'scheduled'].includes(item.job_status ?? '') && item.job_id && <button type="button" className="provider-button" disabled={busy === item.job_id} onClick={() => void cancel(item.job_id!)}>Cancel booking</button>}{item.job_status === 'scheduled' && item.job_id && !item.reschedule_by && rescheduling !== item.job_id && <button type="button" className="provider-button" onClick={() => setRescheduling(item.job_id)}>Ask for a new time</button>}{item.job_status === 'completed' && item.job_id && !item.review_id && <button type="button" className="provider-button" onClick={() => setReviewing(item.job_id)}>Write a review</button>}</div>{item.job_status === 'scheduled' && item.job_id && <RescheduleBox side="customer" otherName={item.provider_name} currentAt={item.scheduled_at}
        open={item.reschedule_by && item.reschedule_at ? { requestedBy: item.reschedule_by, proposedAt: item.reschedule_at, reason: item.reschedule_reason } : null}
        editing={rescheduling === item.job_id} busy={busy === item.job_id} onCloseForm={() => setRescheduling(null)}
        onPropose={(proposedAt, reason) => void proposeTime(item.job_id!, proposedAt, reason)} onAnswer={(answer) => void answerTime(item.job_id!, answer)} />}{item.job_status === 'completed' && item.job_id && !item.review_id && reviewing === item.job_id && <form className="provider-form" onSubmit={(event) => { event.preventDefault(); void review(item.job_id!) }}><StarRating value={rating} onChange={setRating} /><label>Review <span>Optional</span><textarea maxLength={1000} value={comment} onChange={(event) => setComment(event.target.value)} /></label><button className="provider-button provider-button-primary" disabled={busy === item.job_id} type="submit">Submit review</button></form>}</article>)}</div>}</main>
}
