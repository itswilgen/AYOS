import { useEffect, useRef, useState, type ChangeEvent, type FormEvent, type ReactNode } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { ArrowLeft, ArrowRight, Bell, BriefcaseBusiness, CalendarDays, Check, CheckCircle2, ChevronDown, ClipboardList, Clock3, Image as ImageIcon, Inbox, MapPin, Megaphone, MessageCircle, Plus, ShieldCheck, Star, Trash2, Upload, UserRound, Users, Wrench, type LucideIcon } from 'lucide-react'
import { apiRequest } from '../../lib/api/client'
import { messagesService } from '../../services/messages.service'
import { providerWorkspaceService } from '../../services/provider.service'
import type { JobStatus, ProviderJob, ProviderRequest, ProviderService, ProviderServiceArea, ServiceCover } from '../../types/provider'
import { useProviderWorkspace } from './provider-context'
import ServiceCoverEditor from './ServiceCoverEditor'
import RescheduleBox from '../jobs/RescheduleBox'
import { fromPrice } from '../../lib/format/peso'
import { coverDraftFor, type CoverDraft } from './cover-draft'
import { useAuth } from '../../lib/auth/useAuth'
import { apiTime } from '../../lib/time/api-time'
import LinkedText from '../../components/common/LinkedText'
import ServiceModeTags from '../../components/common/ServiceModeTags'
import type { ServiceModes } from '../../types/marketplace'
import ServiceModeFields from './ServiceModeFields'
import ShopAddressPanel from './ShopAddressPanel'
import PrivatePhoto from '../../components/common/PrivatePhoto'
import NotificationTabs from '../../components/common/NotificationTabs'
import { inTab, NOTIFICATION_TABS, unreadTabs, type NotificationCategory, type NotificationTab } from '../../lib/notifications/notification-tabs'

const date = (value: string) => apiTime(value).toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' })
const time = (value: string) => apiTime(value).toLocaleTimeString('en-PH', { hour: 'numeric', minute: '2-digit' })
const dateTime = (value: string) => `${date(value)} · ${time(value)}`
const dayKey = (value: string) => apiTime(value).toDateString()
const localInputValue = (value: string | null) => {
  if (!value) return ''
  const d = apiTime(value)
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}T${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`
}
const jobStatus: Record<JobStatus, string> = {
  accepted: 'Accepted', scheduled: 'Scheduled', in_progress: 'In progress', provider_finished: 'Awaiting customer confirmation', completed: 'Completed', cancelled: 'Cancelled',
}
const jobSteps: JobStatus[] = ['accepted', 'scheduled', 'in_progress', 'provider_finished', 'completed']

function Heading({ eyebrow, title, description, action }: { eyebrow: string; title: string; description: string; action?: ReactNode }) {
  return <div className="provider-page-heading"><div><span className="provider-eyebrow">{eyebrow}</span><h1>{title}</h1><p>{description}</p></div>{action}</div>
}
/** Opens (or reuses) the conversation with the customer behind a request. */
function MessageCustomer({ requestId }: { requestId: string }) {
  const navigate = useNavigate()
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const open = async () => {
    setBusy(true)
    setError('')
    try { navigate(`/provider/messages/${await messagesService.startForRequest(requestId)}`) }
    catch (cause) { setError(cause instanceof Error ? cause.message : 'We couldn’t open the conversation.'); setBusy(false) }
  }
  return <div className="provider-heading-actions"><button type="button" className="provider-button" onClick={() => void open()} disabled={busy}><MessageCircle size={16} aria-hidden="true" />{busy ? 'Opening…' : 'Message customer'}</button>{error && <small role="alert">{error}</small>}</div>
}
function Panel({ title, action, children, className = '' }: { title?: string; action?: ReactNode; children: ReactNode; className?: string }) {
  return <section className={`provider-panel ${className}`}>{title && <div className="provider-panel-head"><h2>{title}</h2>{action}</div>}{children}</section>
}
function Empty({ title, detail, action, icon: Icon = Wrench }: { title: string; detail: string; action?: ReactNode; icon?: LucideIcon }) {
  return <div className="provider-empty"><span><Icon size={22} aria-hidden="true" /></span><h3>{title}</h3><p>{detail}</p>{action}</div>
}
/** Overview metric. Zero reads as "nothing yet" rather than an alarm; `attention` marks work waiting on the provider. */
function Stat({ to, label, value, detail, icon: Icon, attention = false }: { to: string; label: string; value: number; detail: string; icon: LucideIcon; attention?: boolean }) {
  return <Link to={to} className={attention ? 'needs-attention' : undefined}><span className="provider-stat-top"><span>{label}</span><span className="provider-stat-icon" aria-hidden="true"><Icon size={18} /></span></span><strong className={value === 0 ? 'is-zero' : undefined}>{value}</strong><small>{detail}</small></Link>
}
function Pill({ children, tone = 'blue' }: { children: ReactNode; tone?: 'blue' | 'green' | 'amber' | 'muted' }) { return <span className={`provider-pill provider-pill-${tone}`}>{children}</span> }
function RequestCard({ request, actions = false }: { request: ProviderRequest; actions?: boolean }) {
  return <article className="provider-request-card"><div className="provider-request-card-top"><div><span className="provider-card-kicker">CUSTOMER REQUEST · {date(request.createdAt)}</span><h3>{request.service}</h3></div><Pill tone={request.status === 'new' ? 'amber' : request.status === 'accepted' ? 'green' : 'muted'}>{request.status === 'new' ? 'New' : request.status === 'accepted' ? 'Accepted' : 'Declined'}</Pill></div><p>{request.description}</p><div className="provider-card-meta"><span><Users size={16} aria-hidden="true" /> {request.customerName}</span><span><MapPin size={16} aria-hidden="true" /> {request.approximateLocation}</span><span><CalendarDays size={16} aria-hidden="true" /> Preferred {dateTime(request.preferredAt)}</span>{request.photos.length > 0 && <span><ImageIcon size={16} aria-hidden="true" /> {request.photos.length} photo</span>}</div>{actions && <Link className="provider-text-link" to={`/provider/requests/${request.id}`}>View request <ArrowRight size={17} aria-hidden="true" /></Link>}</article>
}
function JobCard({ job }: { job: ProviderJob }) {
  return <article className="provider-job-card"><div className="provider-job-date"><strong>{job.scheduledAt ? apiTime(job.scheduledAt).toLocaleDateString('en-PH', { day: '2-digit' }) : '—'}</strong><span>{job.scheduledAt ? apiTime(job.scheduledAt).toLocaleDateString('en-PH', { month: 'short' }) : 'Set date'}</span></div><div className="provider-job-copy"><span className="provider-card-kicker">{job.customerName} · {job.approximateLocation}</span><h3>{job.service}</h3><p>{job.scheduledAt ? time(job.scheduledAt) : 'Schedule this job with your customer'}</p></div><div className="provider-job-end"><Pill tone={job.status === 'completed' ? 'green' : job.status === 'in_progress' ? 'amber' : 'blue'}>{jobStatus[job.status]}</Pill>{job.reschedule && <Pill tone={job.reschedule.requestedBy === 'customer' ? 'amber' : 'muted'}>{job.reschedule.requestedBy === 'customer' ? 'New time asked' : 'Waiting on new time'}</Pill>}<Link to={`/provider/jobs/${job.id}`}>Details <ArrowRight size={16} aria-hidden="true" /></Link></div></article>
}

export function ProviderOverview() {
  const { data, busy, run } = useProviderWorkspace()
  const { user } = useAuth()
  const hour = new Date().getHours()
  const greeting = hour < 12 ? 'Good morning' : hour < 17 ? 'Good afternoon' : 'Good evening'
  const firstName = user?.name.trim().split(/\s+/)[0] || 'there'
  const newRequests = data.requests.filter((item) => item.status === 'new')
  const upcoming = data.jobs.filter((item) => item.status === 'accepted' || item.status === 'scheduled')
  const active = data.jobs.filter((item) => item.status === 'in_progress' || item.status === 'provider_finished')
  const completed = data.jobs.filter((item) => item.status === 'completed')
  const today = data.jobs.filter((item) => item.scheduledAt && dayKey(item.scheduledAt) === new Date().toDateString() && !['completed', 'cancelled'].includes(item.status))
  const rating = data.reviews.length ? (data.reviews.reduce((sum, item) => sum + item.rating, 0) / data.reviews.length).toFixed(1) : '—'
  const accessPaused = data.access.kind === 'trial' && data.access.successfulClients >= data.access.limit
  const canReceive = data.acceptingRequests && !accessPaused
  return <>
    <Heading eyebrow="YOUR WORKSPACE" title={`${greeting}, ${firstName}`} description="Here’s what’s happening with your services today." action={<Link className="provider-button provider-button-primary" to="/provider/requests">View requests <ArrowRight size={17} /></Link>} />
    <div className="provider-overview-banner"><div className="provider-banner-main"><span className="provider-eyebrow">PROVIDER STATUS</span><h2>{canReceive ? 'Ready for new customers' : accessPaused ? 'New opportunities paused' : 'Not receiving new requests'}</h2><p>{accessPaused ? 'Your free client quota is complete. Existing jobs and your customer account remain available.' : 'Your profile and service areas help local customers find the right support.'}</p></div><div className="provider-status-side"><Pill tone={canReceive ? 'green' : 'amber'}>{canReceive ? 'Active' : 'Paused'}</Pill><span><ShieldCheck size={17} aria-hidden="true" /> {data.profile.verified ? 'Identity verified' : 'Verification pending'}</span><label className="provider-switch"><input type="checkbox" role="switch" checked={data.acceptingRequests} disabled={busy || accessPaused} onChange={(event) => void run((id, name) => providerWorkspaceService.setAcceptingRequests(id, name, event.target.checked), event.target.checked ? 'You are receiving new opportunities.' : 'New opportunities are paused.')} /><span>Receive requests</span></label></div></div>
    <div className="provider-stat-grid"><Stat to="/provider/requests" label="New requests" value={newRequests.length} detail="Awaiting your reply" icon={ClipboardList} attention={newRequests.length > 0} /><Stat to="/provider/jobs" label="Upcoming jobs" value={upcoming.length} detail="Accepted or scheduled" icon={CalendarDays} /><Stat to="/provider/jobs" label="Jobs in progress" value={active.length} detail="Including work awaiting confirmation" icon={Clock3} /><Stat to="/provider/reviews" label="Completed services" value={completed.length} detail={data.reviews.length ? `Rating ${rating} from ${data.reviews.length} review${data.reviews.length === 1 ? '' : 's'}` : 'No reviews yet'} icon={CheckCircle2} /></div>
    <div className="provider-overview-grid"><Panel title="New customer requests" action={<Link to="/provider/requests">See all <ArrowRight size={15} /></Link>}>{newRequests.length ? <div className="provider-compact-list">{newRequests.slice(0, 2).map((item) => <Link to={`/provider/requests/${item.id}`} key={item.id}><span className="provider-list-icon"><Wrench size={19} /></span><span><strong>{item.service}</strong><small>{item.approximateLocation}</small></span><ArrowRight size={17} /></Link>)}</div> : <Empty icon={Inbox} title="No new requests" detail="Matching customer opportunities will appear here." action={<Link className="provider-text-link" to="/provider/service-areas">Check your service areas <ArrowRight size={15} aria-hidden="true" /></Link>} />}</Panel><Panel title="Today’s schedule" action={<Link to="/provider/schedule">Full schedule <ArrowRight size={15} /></Link>}>{today.length ? <div className="provider-timeline">{today.sort((a, b) => apiTime(a.scheduledAt || '').getTime() - apiTime(b.scheduledAt || '').getTime()).map((item) => <Link to={`/provider/jobs/${item.id}`} key={item.id}><time>{item.scheduledAt && time(item.scheduledAt)}</time><span><strong>{item.service}</strong><small>{item.approximateLocation}</small></span></Link>)}</div> : <Empty icon={CalendarDays} title="No jobs today" detail="Scheduled services for today will appear here." />}</Panel></div>
    <div className="provider-access-strip"><span className="provider-access-icon" aria-hidden="true"><ShieldCheck size={20} /></span><div><span className="provider-eyebrow">YOUR PROVIDER ACCESS</span><strong>{data.access.kind === 'lifetime' ? 'Lifetime access active' : `${data.access.successfulClients} of ${data.access.limit} free successful clients used`}</strong><p>{data.access.kind === 'lifetime' ? 'You can continue receiving standard customer opportunities.' : 'Only customer-confirmed completed services count toward your quota.'}</p></div>{data.access.kind !== 'lifetime' && <div className="provider-progress" aria-hidden="true"><span style={{ width: `${data.access.limit ? Math.min(100, data.access.successfulClients / data.access.limit * 100) : 0}%` }} /></div>}<Link to="/provider/access">View access <ArrowRight size={17} /></Link></div>
  </>
}

export function ProviderRequests() {
  const { data } = useProviderWorkspace()
  const [filter, setFilter] = useState<'new' | 'accepted' | 'declined'>('new')
  const requests = data.requests.filter((item) => item.status === filter)
  return <><Heading eyebrow="CUSTOMER OPPORTUNITIES" title="Requests" description="Review the work customers need before deciding what to take on." /><div className="provider-tabs" role="group" aria-label="Filter requests">{(['new', 'accepted', 'declined'] as const).map((status) => <button key={status} type="button" className={filter === status ? 'is-active' : ''} aria-pressed={filter === status} onClick={() => setFilter(status)}>{status === 'new' ? 'New' : status === 'accepted' ? 'Accepted' : 'Declined'} <span>{data.requests.filter((item) => item.status === status).length}</span></button>)}</div>{requests.length ? <div className="provider-card-stack">{requests.map((item) => <RequestCard key={item.id} request={item} actions />)}</div> : <Panel><Empty icon={ClipboardList} title={`No ${filter} requests`} detail={filter === 'new' ? 'We’ll show matching customer opportunities here when they become available.' : 'Requests in this state will appear here.'} /></Panel>}<p className="provider-privacy-note"><ShieldCheck size={16} aria-hidden="true" /> Exact customer addresses are hidden until the appropriate booking stage.</p></>
}

export function ProviderRequestDetails() {
  const { id } = useParams()
  const navigate = useNavigate()
  const { data, busy, run } = useProviderWorkspace()
  const request = data.requests.find((item) => item.id === id)
  if (!request) return <Panel><Empty icon={ClipboardList} title="Request not found" detail="It may have been removed or is no longer available." action={<Link to="/provider/requests" className="provider-button">Back to requests</Link>} /></Panel>
  const accept = async () => { if (await run((userId, name) => providerWorkspaceService.acceptRequest(userId, name, request.id), 'Request accepted. Add a schedule when you agree on a time.')) navigate('/provider/jobs') }
  const decline = async () => { if (await run((userId, name) => providerWorkspaceService.declineRequest(userId, name, request.id), 'Request declined.')) navigate('/provider/requests') }
  return <><Link className="provider-back" to="/provider/requests"><ArrowLeft size={17} /> All requests</Link><Heading eyebrow={`REQUEST ${request.id.toUpperCase()}`} title={request.service} description={`From ${request.customerName} · Received ${dateTime(request.createdAt)}`} action={<div className="provider-heading-actions"><Pill tone={request.status === 'new' ? 'amber' : 'green'}>{request.status === 'new' ? 'Needs a response' : request.status}</Pill><MessageCustomer requestId={request.id} /></div>} /><div className="provider-detail-grid provider-match-grid"><Panel title="About this request"><h3 className="provider-detail-label">Problem description</h3><p className="provider-detail-copy">{request.description}</p><h3 className="provider-detail-label">Customer notes</h3><p className="provider-detail-copy">{request.notes || 'No additional notes.'}</p><h3 className="provider-detail-label">Customer photos</h3>{request.photos.length ? <div className="provider-photo-grid">{request.photos.map((photo) => <div key={photo}><PrivatePhoto src={photo} alt={`Sample reference for ${request.service}`} label="Open image" /></div>)}</div> : <p className="provider-detail-copy">No photos attached.</p>}</Panel><div className="provider-detail-aside"><Panel title="Visit details"><dl className="provider-detail-list"><div><dt><MapPin size={17} /> {request.serviceMode === 'shop' ? 'Where' : 'Approximate area'}</dt><dd>{request.approximateLocation}</dd></div><div><dt><Clock3 size={17} /> Preferred time</dt><dd>{dateTime(request.preferredAt)}</dd></div><div><dt><Users size={17} /> Customer</dt><dd>{request.customerName}</dd></div></dl><p className="provider-privacy-note">{request.serviceMode === 'shop' ? 'The customer comes to your shop. They see your exact shop address once you accept.' : 'The customer’s exact address is not shown at this stage.'}</p></Panel>{request.status === 'new' && <Panel title="Your response"><p className="provider-muted">Accept only when this service fits your skills and availability.</p><div className="provider-action-row"><button className="provider-button provider-button-primary" type="button" disabled={busy} onClick={() => void accept()}>Accept request</button><button className="provider-button" type="button" disabled={busy} onClick={() => void decline()}>Decline</button></div></Panel>}</div></div></>
}

export function ProviderJobs() {
  const { data } = useProviderWorkspace()
  const [filter, setFilter] = useState<'active' | 'upcoming' | 'completed' | 'cancelled'>('active')
  const filters: Record<typeof filter, JobStatus[]> = { active: ['in_progress', 'provider_finished'], upcoming: ['accepted', 'scheduled'], completed: ['completed'], cancelled: ['cancelled'] }
  const jobs = data.jobs.filter((item) => filters[filter].includes(item.status))
  return <><Heading eyebrow="SERVICE WORK" title="My Jobs" description="Follow each job from acceptance through customer confirmation." /><div className="provider-tabs" role="group" aria-label="Filter jobs">{(['active', 'upcoming', 'completed', 'cancelled'] as const).map((status) => <button key={status} type="button" className={filter === status ? 'is-active' : ''} aria-pressed={filter === status} onClick={() => setFilter(status)}>{status[0].toUpperCase() + status.slice(1)} <span>{data.jobs.filter((item) => filters[status].includes(item.status)).length}</span></button>)}</div>{jobs.length ? <div className="provider-card-stack">{jobs.map((item) => <JobCard key={item.id} job={item} />)}</div> : <Panel><Empty icon={BriefcaseBusiness} title={`No ${filter} jobs`} detail={filter === 'active' ? 'Accepted customer requests will appear here once work starts.' : 'Jobs in this stage will appear here.'} /></Panel>}</>
}

export function ProviderJobDetails() {
  const { id } = useParams()
  const { data, busy, run } = useProviderWorkspace()
  const job = data.jobs.find((item) => item.id === id)
  const [schedule, setSchedule] = useState(localInputValue(job?.scheduledAt ?? null))
  const [rescheduling, setRescheduling] = useState(false)
  if (!job) return <Panel><Empty icon={BriefcaseBusiness} title="Job not found" detail="This job is not in your workspace." action={<Link to="/provider/jobs" className="provider-button">Back to jobs</Link>} /></Panel>
  const stepIndex = jobSteps.indexOf(job.status)
  const saveSchedule = (event: FormEvent) => { event.preventDefault(); void run((userId, name) => providerWorkspaceService.scheduleJob(userId, name, job.id, new Date(schedule).toISOString()), 'Job scheduled.') }
  return <><Link className="provider-back" to="/provider/jobs"><ArrowLeft size={17} /> My Jobs</Link><Heading eyebrow={`JOB ${job.id.toUpperCase()}`} title={job.service} description={`${job.customerName} · ${job.approximateLocation}`} action={<div className="provider-heading-actions"><Pill tone={job.status === 'completed' ? 'green' : job.status === 'in_progress' ? 'amber' : 'blue'}>{jobStatus[job.status]}</Pill><MessageCustomer requestId={job.requestId} /></div>} /><div className="provider-detail-grid provider-match-grid"><Panel title="Job progress"><ol className="provider-steps">{jobSteps.map((step, index) => <li key={step} className={index < stepIndex ? 'is-done' : index === stepIndex ? 'is-current' : ''}><span>{index < stepIndex ? <Check size={16} /> : index + 1}</span><div><strong>{step === 'provider_finished' ? 'Customer confirmation' : jobStatus[step]}</strong><small>{step === 'provider_finished' ? 'Provider has finished; customer confirmation is pending.' : step === 'completed' ? 'Only confirmed services count toward quota.' : ''}</small></div></li>)}</ol></Panel><div className="provider-detail-aside"><Panel title="Visit information"><dl className="provider-detail-list"><div><dt><CalendarDays size={17} /> Scheduled visit</dt><dd>{job.scheduledAt ? dateTime(job.scheduledAt) : 'Not scheduled yet'}</dd></div><div><dt><MapPin size={17} /> {job.serviceMode === 'shop' ? 'Your shop' : 'Service address'}</dt><dd>{job.address || job.approximateLocation}</dd></div><div><dt><Users size={17} /> Customer</dt><dd>{job.customerName}</dd></div></dl></Panel>{job.status === 'scheduled' && <Panel title="Visit time"><RescheduleBox side="provider" otherName={job.customerName} currentAt={job.scheduledAt} open={job.reschedule} editing={rescheduling} busy={busy}
          onCloseForm={() => setRescheduling(false)}
          onPropose={(proposedAt, reason) => void run(() => providerWorkspaceService.requestReschedule(job.id, proposedAt, reason), 'New time sent to the customer.').then((ok) => { if (ok) setRescheduling(false) })}
          onAnswer={(answer) => void run(() => providerWorkspaceService.answerReschedule(job.id, answer), { accept: 'Visit moved to the new time.', decline: 'The visit stays at the original time.', withdraw: 'Your request was withdrawn.' }[answer])} />
          {!job.reschedule && !rescheduling && <><p className="provider-muted">Can't make it? Ask the customer for a new time. The visit stays as it is until they accept.</p><button type="button" className="provider-button" disabled={busy} onClick={() => setRescheduling(true)}>Ask for a new time</button></>}</Panel>}{job.status === 'accepted' && <Panel title="Schedule this job"><form className="provider-form" onSubmit={saveSchedule}><label>Agreed visit date and time<input required type="datetime-local" value={schedule} onChange={(event) => setSchedule(event.target.value)} /></label><button className="provider-button provider-button-primary" disabled={busy || !schedule} type="submit">Save schedule</button></form></Panel>}{job.status === 'scheduled' && <Panel title="Ready to begin?"><p className="provider-muted">Start the job when you begin the agreed work.</p><button className="provider-button provider-button-primary" disabled={busy} onClick={() => void run((userId, name) => providerWorkspaceService.startJob(userId, name, job.id), 'Job is in progress.')}>Start job</button></Panel>}{job.status === 'in_progress' && <Panel title="Work complete?"><p className="provider-muted">Mark your work finished. The job stays open until the customer confirms it.</p><button className="provider-button provider-button-primary" disabled={busy} onClick={() => void run((userId, name) => providerWorkspaceService.finishJob(userId, name, job.id), 'Work marked finished. Customer confirmation is pending.')}>Mark work finished</button></Panel>}{job.status === 'provider_finished' && <Panel title="Waiting for confirmation"><p className="provider-muted">The customer will confirm completion from their account. This job stays open until then.</p></Panel>}</div></div></>
}

export function ProviderSchedule() {
  const { data } = useProviderWorkspace()
  const scheduled = data.jobs.filter((item) => item.scheduledAt && !['completed', 'cancelled'].includes(item.status)).sort((a, b) => apiTime(a.scheduledAt || '').getTime() - apiTime(b.scheduledAt || '').getTime())
  const today = new Date()
  const tomorrow = new Date(today); tomorrow.setDate(today.getDate() + 1)
  const weekEnd = new Date(today); weekEnd.setDate(today.getDate() + 7)
  const sections = [
    { title: 'Today', items: scheduled.filter((item) => item.scheduledAt && dayKey(item.scheduledAt) === today.toDateString()) },
    { title: 'Tomorrow', items: scheduled.filter((item) => item.scheduledAt && dayKey(item.scheduledAt) === tomorrow.toDateString()) },
    { title: 'Later this week', items: scheduled.filter((item) => item.scheduledAt && apiTime(item.scheduledAt) > tomorrow && apiTime(item.scheduledAt) <= weekEnd && dayKey(item.scheduledAt) !== tomorrow.toDateString()) },
  ]
  return <><Heading eyebrow="PLAN YOUR WEEK" title="Schedule" description="A simple list of agreed visits and the work coming up." />{sections.map((section) => <Panel key={section.title} title={section.title} className="provider-schedule-panel">{section.items.length ? <div className="provider-timeline">{section.items.map((job) => <Link key={job.id} to={`/provider/jobs/${job.id}`}><time>{job.scheduledAt && time(job.scheduledAt)}</time><span><strong>{job.service}</strong><small>{job.customerName} · {job.approximateLocation}</small></span><ArrowRight size={17} /></Link>)}</div> : <p className="provider-quiet">No visits planned for {section.title.toLowerCase()}.</p>}</Panel>)}<p className="provider-privacy-note"><CalendarDays size={16} /> Accepted jobs without an agreed time appear in <Link to="/provider/jobs">My Jobs</Link>.</p></>
}

export function ProviderServices() {
  const { data, busy, run } = useProviderWorkspace()
  const [categories, setCategories] = useState<{ id: number; name: string }[]>([])
  const [optionsError, setOptionsError] = useState(false)
  const [editing, setEditing] = useState<string | null>(null)
  const [category, setCategory] = useState('')
  const [description, setDescription] = useState('')
  const [price, setPrice] = useState('')
  const [modes, setModes] = useState<ServiceModes>({ home: true, shop: false })
  const [newModes, setNewModes] = useState<ServiceModes>({ home: true, shop: false })
  const hasShop = data.profile.shop !== null
  const [coverDraft, setCoverDraft] = useState<CoverDraft>(coverDraftFor())
  const [newCategory, setNewCategory] = useState('')
  const [newDescription, setNewDescription] = useState('')
  const [newPrice, setNewPrice] = useState('')
  const editPanel = useRef<HTMLDivElement>(null)
  // Editing opens its own card below the add bar; bring it into view.
  useEffect(() => { if (editing) editPanel.current?.scrollIntoView({ behavior: 'smooth', block: 'start' }) }, [editing])
  useEffect(() => { let active = true; void apiRequest<{ data: { id: number; name: string }[] }>('/service-categories').then((result) => { if (active) setCategories(result.data) }).catch(() => { if (active) setOptionsError(true) }); return () => { active = false } }, [])
  const editingService = data.services.find((item) => item.id === editing) ?? null
  const resetForm = () => { if (coverDraft.previewUrl) URL.revokeObjectURL(coverDraft.previewUrl); setEditing(null); setCategory(''); setDescription(''); setPrice(''); setCoverDraft(coverDraftFor()) }
  const startEdit = (item: ProviderService) => { resetForm(); setEditing(item.id); setModes({ home: item.homeService, shop: item.shopVisit }); setCategory(item.category); setDescription(item.description); setPrice(item.startingPrice === null ? '' : String(item.startingPrice)); setCoverDraft(coverDraftFor(item.cover)) }
  const coverStep = (serviceId: string, existing: ServiceCover | null) => {
    const { file, layout, remove } = coverDraft
    if (file) return { message: 'Cover sent to AYOS for review.', action: () => providerWorkspaceService.uploadServiceCover(serviceId, file, layout).catch((cause: unknown) => { throw new Error(`Service saved, but the cover didn’t upload. ${cause instanceof Error ? cause.message : ''}`.trim()) }) }
    if (remove && existing) return { message: 'Cover removed.', action: () => providerWorkspaceService.removeServiceCover(serviceId) }
    if (existing && (existing.fit !== layout.fit || existing.focusX !== layout.focusX || existing.focusY !== layout.focusY)) return { message: 'Cover position saved.', action: () => providerWorkspaceService.updateServiceCover(serviceId, layout) }
    return null
  }
  const save = async (event: FormEvent) => {
    event.preventDefault()
    let savedId = editing
    const saved = await run(async (id, name) => {
      const result = await providerWorkspaceService.saveService(id, name, { id: editing || undefined, category, description, startingPrice: price.trim() === '' ? null : Number(price), homeService: modes.home, shopVisit: modes.shop })
      savedId = result.services.find((item) => item.category === category)?.id ?? null
      return result
    }, editing ? 'Service updated.' : 'Service added.')
    if (!saved || !savedId) return
    const step = coverStep(savedId, editingService?.cover ?? null)
    if (!step || await run(step.action, step.message)) resetForm()
    else setEditing(savedId)
  }
  const addService = async (event: FormEvent) => {
    event.preventDefault()
    const added = await run((id, name) => providerWorkspaceService.saveService(id, name, { category: newCategory, description: newDescription, startingPrice: newPrice.trim() === '' ? null : Number(newPrice), homeService: newModes.home, shopVisit: newModes.shop }), 'Service added. Use “Edit · Add cover” to give it a photo.')
    if (added) { setNewCategory(''); setNewDescription(''); setNewPrice(''); setNewModes({ home: true, shop: false }) }
  }
  const offeredNames = new Set(data.services.map((item) => item.category))
  const coverHiddenReason = !data.acceptingRequests ? 'Turn on “Receive requests” on your Overview page so customers can see it.'
    : data.access.kind === 'trial' && data.access.successfulClients >= data.access.limit ? 'New requests are paused because you reached the free client limit. See Quota & Access.'
      : !data.areas.some((area) => area.active) && !data.services.some((item) => item.active && item.shopVisit) ? 'Add a service area so customers near you can see it.' : null
  const coverTag = (item: ProviderService) => item.cover?.status === 'approved' && (coverHiddenReason || !item.active) ? { label: 'Cover approved · not showing yet', tone: 'pending' } : item.cover ? { label: coverStatusLabel[item.cover.status], tone: item.cover.status } : null
  const coverPreview = {
    providerName: data.profile.displayName, category: category || 'Your service', description,
    rating: data.reviews.length ? data.reviews.reduce((sum, review) => sum + review.rating, 0) / data.reviews.length : null,
    reviewCount: data.reviews.length, completedServices: data.jobs.filter((job) => job.status === 'completed').length,
    verified: data.profile.verified, areaLabel: data.areas.find((area) => area.active)?.city ?? '',
  }
  return <><Heading eyebrow="YOUR OFFERINGS" title="My Services" description="Keep your offered services accurate so the right customers can find you." />
    {/* Adding is one horizontal bar above the list; editing (with the cover photo) opens in its own card below it. */}
    <Panel title="Add a service" className="provider-add-service"><form className="provider-form provider-add-bar" onSubmit={(event) => void addService(event)}>
      <label><span className="provider-add-label">Service</span><select required value={newCategory} onChange={(event) => setNewCategory(event.target.value)}><option value="">Choose a service</option>{categories.filter((item) => !offeredNames.has(item.name)).map((item) => <option key={item.id} value={item.name}>{item.name}</option>)}</select></label>
      <label><span className="provider-add-label">What you do <small>Optional</small></span><input maxLength={240} placeholder="For example: cleaning, freon and repair" value={newDescription} onChange={(event) => setNewDescription(event.target.value)} /></label>
      <label><span className="provider-add-label">Starting price <small>Optional</small></span><span className="provider-price-input"><span aria-hidden="true">₱</span><input type="number" inputMode="numeric" min={50} max={500000} step={1} placeholder="500" value={newPrice} onChange={(event) => setNewPrice(event.target.value)} /></span></label>
      <button className="provider-button provider-button-primary" disabled={busy || !newCategory || optionsError || (!newModes.home && !newModes.shop)} type="submit"><Plus size={17} /> Add service</button>
      <ServiceModeFields value={newModes} onChange={setNewModes} hasShop={hasShop} />
    </form>{optionsError && <p className="provider-inline-warning">Categories could not load. Try again later.</p>}</Panel>
    {editing && <div ref={editPanel} className="provider-edit-service"><Panel title="Edit service"><form className="provider-form" onSubmit={(event) => void save(event)}><label>Service category<select required value={category} onChange={(event) => setCategory(event.target.value)}><option value="">Choose a category</option>{categories.map((item) => <option key={item.id} value={item.name}>{item.name}</option>)}{editing && !categories.some((item) => item.name === category) && <option value={category}>{category}</option>}</select></label>{optionsError && <p className="provider-inline-warning">Categories could not load. Try again later.</p>}<label>What you do<textarea rows={4} maxLength={240} placeholder="Describe the work customers can request" value={description} onChange={(event) => setDescription(event.target.value)} /></label><label>Starting price <span>Optional · customers see “{price && Number(price) >= 50 ? fromPrice(Number(price)) : 'From ₱500'}”</span><span className="provider-price-input"><span aria-hidden="true">₱</span><input type="number" inputMode="numeric" min={50} max={500000} step={1} placeholder="500" value={price} onChange={(event) => setPrice(event.target.value)} /></span><small className="provider-field-hint">The lowest you usually charge for a simple job. Leave it empty if the price really depends on the job.</small></label><ServiceModeFields value={modes} onChange={setModes} hasShop={hasShop} /><ServiceCoverEditor existing={editingService?.cover ?? null} draft={coverDraft} onChange={setCoverDraft} preview={coverPreview} serviceActive={editingService?.active ?? true} hiddenReason={coverHiddenReason} disabled={busy} /><div className="provider-action-row"><button className="provider-button provider-button-primary" disabled={busy || !category || optionsError || (!modes.home && !modes.shop)} type="submit">{editing ? 'Save service' : 'Add service'}</button>{editing && <button type="button" className="provider-button" onClick={resetForm}>Cancel</button>}</div></form></Panel></div>}
    <Panel title="Offered services">{data.services.length ? <div className="provider-setting-list">{data.services.map((item) => { const tag = coverTag(item); return <div key={item.id}>{item.cover ? <img className="provider-cover-thumb" src={item.cover.image} alt="" /> : <span className="provider-list-icon"><Wrench size={19} /></span>}<div><strong>{item.category}</strong><small>{item.description || 'No description yet'}</small>{item.startingPrice !== null && <span className="provider-price-tag">{fromPrice(item.startingPrice)}</span>}<ServiceModeTags home={item.homeService} shop={item.shopVisit} />{tag && <span className={`provider-cover-tag is-${tag.tone}`}>{tag.label}</span>}</div><Pill tone={item.active ? 'green' : 'muted'}>{item.active ? 'Active' : 'Disabled'}</Pill><button type="button" onClick={() => startEdit(item)}>{item.cover ? 'Edit' : 'Edit · Add cover'}</button><button type="button" disabled={busy} onClick={() => void run((id, name) => providerWorkspaceService.toggleService(id, name, item.id), item.active ? 'Service disabled.' : 'Service activated.')}>{item.active ? 'Disable' : 'Enable'}</button></div> })}</div> : <Empty title="No services yet" detail="Add your first service to describe the work you offer." />}</Panel></>
}

const coverStatusLabel: Record<ServiceCover['status'], string> = { pending: 'Cover waiting for review', approved: 'Cover on the Home page', rejected: 'Cover not approved' }

/** The city picker's "All cities and municipalities" choice: the whole province (or region, where there are no provinces). */
const ALL_CITIES = '*'

export function ProviderAreas() {
  const { data, busy, run } = useProviderWorkspace()
  const [options, setOptions] = useState<{ region: string; province: string; cities: string[] }[]>([])
  const [optionsError, setOptionsError] = useState(false)
  const [region, setRegion] = useState('')
  const [province, setProvince] = useState('')
  const [city, setCity] = useState('')
  const [barangay, setBarangay] = useState('')
  const [barangays, setBarangays] = useState<string[]>([])
  useEffect(() => { let active = true; void providerWorkspaceService.getAreaOptions().then((items) => { if (active) setOptions(items) }).catch(() => { if (active) setOptionsError(true) }); return () => { active = false } }, [])
  const selection = options.find((item) => item.region === region && item.province === province)
  useEffect(() => { if (!city || city === ALL_CITIES) return; let active = true; void providerWorkspaceService.getAreaBarangays(region, province, city).then((items) => { if (active) setBarangays(items) }).catch(() => { if (active) setBarangays([]) }); return () => { active = false } }, [region, province, city])
  // "All" means a whole province, or a whole region that has no provinces. Independent cities ("No province") are picked one by one.
  const allCities = city === ALL_CITIES
  const save = async (event: FormEvent) => { event.preventDefault(); if (await run((id, name) => providerWorkspaceService.addArea(id, name, allCities ? { region, province, allCities: true } : { region, province, city, barangay }), 'Service area added.')) { setCity(''); setBarangay('') } }
  return <><Heading eyebrow="WHERE YOU WORK" title="Service Areas" description="List the towns where you accept jobs. Your residential address stays private." /><div className="provider-detail-grid provider-areas-grid"><Panel title="Your coverage" className="provider-coverage-panel"><div className="provider-coverage-body">{data.areas.length ? <div className="provider-setting-list">{data.areas.map((area: ProviderServiceArea) => <div key={area.id}><span className="provider-list-icon"><MapPin size={19} /></span><div>{area.allCities ? <><strong>All of {area.province || area.region}</strong><small>Every city and municipality · {area.region}</small></> : <><strong>{area.city}{area.barangay ? ` · ${area.barangay}` : ''}</strong><small>{area.province} · {area.region}</small></>}</div><Pill tone="green">Active</Pill><button type="button" disabled={busy} className="provider-remove" onClick={() => void run((id, name) => providerWorkspaceService.removeArea(id, name, area.id), 'Service area removed.')}><Trash2 size={16} /> Remove</button></div>)}</div> : <Empty icon={MapPin} title="No service areas" detail="Add a city or municipality where you can take customer jobs." />}</div></Panel><Panel title="Add service area"><form className="provider-form" onSubmit={save}><label>Region<select required value={region} onChange={(event) => { const next = options.find((item) => item.region === event.target.value); setRegion(event.target.value); setProvince(next?.province || ''); setCity('') }}><option value="">Choose a region</option>{Array.from(new Set(options.map((item) => item.region))).map((item) => <option key={item} value={item}>{item}</option>)}</select></label><label>Province <span>Optional in some regions</span><select value={province} onChange={(event) => { setProvince(event.target.value); setCity('') }}><option value="">Choose a province</option>{options.filter((item) => item.region === region).map((item) => <option key={item.province || 'none'} value={item.province}>{item.province || 'No province'}</option>)}</select></label><label>City or municipality<select required value={city} onChange={(event) => { setCity(event.target.value); setBarangay('') }}><option value="">Choose a city</option>{selection && (province || !options.some((item) => item.region === region && item.province)) && <option value={ALL_CITIES}>All cities and municipalities</option>}{selection?.cities.map((item) => <option key={item} value={item}>{item}</option>)}</select></label>{allCities ? <p className="provider-area-all-note">Customers anywhere in {province || region} can find you.</p> : <label>Barangay <span>Optional</span><select value={barangay} onChange={(event) => setBarangay(event.target.value)}><option value="">Whole city or municipality</option>{(city ? barangays : []).map((item) => <option key={item} value={item}>{item}</option>)}</select></label>}{optionsError && <p className="provider-inline-warning">Location options could not load. Try again later.</p>}<button className="provider-button provider-button-primary" type="submit" disabled={busy || !city || optionsError}><Plus size={17} /> Add area</button></form></Panel></div><p className="provider-privacy-note"><ShieldCheck size={16} /> Service areas describe where you work. They are separate from your home address.</p></>
}

export function ProviderReviews() {
  const { data } = useProviderWorkspace()
  const [ratingFilter, setRatingFilter] = useState<'all' | 5 | 4 | 3 | 2 | 1>('all')
  const reviews = data.reviews.filter((item) => ratingFilter === 'all' || item.rating === ratingFilter)
  const average = data.reviews.length ? (data.reviews.reduce((sum, item) => sum + item.rating, 0) / data.reviews.length).toFixed(1) : '—'
  const completed = data.jobs.filter((item) => item.status === 'completed').length
  return <><Heading eyebrow="YOUR REPUTATION" title="Reviews" description="See how customers experienced your work." /><div className="provider-review-summary"><div><Star size={24} fill="currentColor" /><strong>{average}</strong><span>Overall rating</span></div><div><strong>{data.reviews.length}</strong><span>Reviews</span></div><div><strong>{completed}</strong><span>Completed services</span></div></div><div className="provider-tabs" role="group" aria-label="Filter reviews">{(['all', 5, 4, 3, 2, 1] as const).map((rating) => <button key={rating} type="button" className={ratingFilter === rating ? 'is-active' : ''} aria-pressed={ratingFilter === rating} onClick={() => setRatingFilter(rating)}>{rating === 'all' ? 'All reviews' : `${rating} stars`}</button>)}</div>{reviews.length ? <div className="provider-card-stack">{reviews.map((item) => <article className="provider-review" key={item.id}><div><span aria-label={`${item.rating} out of 5 stars`}>{Array.from({ length: 5 }, (_, index) => <Star key={index} size={16} fill={index < item.rating ? 'currentColor' : 'none'} />)}</span><time>{date(item.date)}</time></div><p>{item.comment}</p><small>{item.service} · {item.customerName}</small></article>)}</div> : <Panel><Empty icon={Star} title="No reviews here yet" detail={ratingFilter === 'all' ? 'Customer reviews will appear after services are completed and rated.' : 'Try another star rating or view all reviews.'} /></Panel>}</>
}

function readImage(file: File): Promise<string> {
  if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 2_000_000) return Promise.reject(new Error('Choose a JPEG, PNG, or WebP image smaller than 2 MB.'))
  return new Promise((resolve, reject) => {
    const reader = new FileReader()
    reader.onload = () => typeof reader.result === 'string' ? resolve(reader.result) : reject(new Error('This image could not be opened.'))
    reader.onerror = () => reject(new Error('This image could not be opened.'))
    reader.readAsDataURL(file)
  })
}

export function ProviderProfilePage() {
  const { data, busy, run } = useProviderWorkspace()
  const [displayName, setDisplayName] = useState(data.profile.displayName)
  const [bio, setBio] = useState(data.profile.bio)
  const [yearsExperience, setYearsExperience] = useState(String(data.profile.yearsExperience))
  const [portfolioTitle, setPortfolioTitle] = useState('')
  const [portfolioCategory, setPortfolioCategory] = useState('')
  const [portfolioImage, setPortfolioImage] = useState('')
  const [portfolioFile, setPortfolioFile] = useState<File | null>(null)
  const [fileError, setFileError] = useState('')
  const save = (event: FormEvent) => { event.preventDefault(); void run((id, name) => providerWorkspaceService.saveProfile(id, name, { displayName, bio, yearsExperience: Number(yearsExperience) }), 'Profile saved.') }
  const uploadPhoto = async (event: ChangeEvent<HTMLInputElement>) => {
    const file = event.target.files?.[0]
    if (!file) return
    setFileError('')
    try { await readImage(file); await run((id, name) => providerWorkspaceService.setProfilePhoto(id, name, file), 'Profile photo updated.') }
    catch (cause) { setFileError(cause instanceof Error ? cause.message : 'Could not open that image.') }
    event.target.value = ''
  }
  const selectWork = async (event: ChangeEvent<HTMLInputElement>) => {
    const file = event.target.files?.[0]
    if (!file) return
    setFileError('')
    try { setPortfolioImage(await readImage(file)); setPortfolioFile(file) }
    catch (cause) { setFileError(cause instanceof Error ? cause.message : 'Could not open that image.') }
    event.target.value = ''
  }
  const addWork = async (event: FormEvent) => { event.preventDefault(); if (!portfolioFile) { setFileError('Choose a work image first.'); return } if (await run((id, name) => providerWorkspaceService.addPortfolioItem(id, name, { title: portfolioTitle.trim(), category: portfolioCategory.trim(), image: portfolioFile }), 'Work sample added.')) { setPortfolioTitle(''); setPortfolioCategory(''); setPortfolioImage(''); setPortfolioFile(null) } }
  return <><Heading eyebrow="PUBLIC PROVIDER IDENTITY" title="Profile" description="Show customers what you do and the experience you bring." /><div className="provider-detail-grid provider-profile-grid"><Panel title="Professional details"><div className="provider-profile-intro"><span className="provider-profile-photo">{data.profile.photo ? <img src={data.profile.photo} alt="Your profile" /> : <UserRound size={29} aria-hidden="true" />}</span><div><strong>{data.profile.displayName}</strong><small>{data.profile.verified ? <><ShieldCheck size={15} /> Identity verified</> : 'Verification pending'}</small><label className="provider-upload-link"><Upload size={16} /> Change photo<input className="sr-only" type="file" accept="image/jpeg,image/png,image/webp" onChange={(event) => void uploadPhoto(event)} /></label></div></div><form className="provider-form" onSubmit={save}><label>Provider display name<input required maxLength={80} value={displayName} onChange={(event) => setDisplayName(event.target.value)} /></label><label>Professional bio<textarea rows={5} maxLength={500} value={bio} onChange={(event) => setBio(event.target.value)} placeholder="Briefly describe your skills and experience" /></label><label>Years of experience<input type="number" min="0" max="70" required value={yearsExperience} onChange={(event) => setYearsExperience(event.target.value)} /></label><button className="provider-button provider-button-primary" type="submit" disabled={busy}>Save profile</button></form><p className="provider-privacy-note"><ShieldCheck size={16} /> Your residential address and identity documents are never part of this public profile.</p></Panel><div className="provider-detail-aside"><Panel title="At a glance" className="provider-glance-panel"><dl className="provider-detail-list"><div><dt>Services</dt><dd>{data.services.filter((item) => item.active).map((item) => item.category).join(', ') || 'None yet'}</dd></div><div><dt>Service areas</dt><dd>{data.areas.map((item) => item.city).join(', ') || 'None yet'}</dd></div><div><dt>Verification</dt><dd>{data.profile.verified ? 'Identity verified' : 'Pending'}</dd></div></dl><div className="provider-link-pair"><Link to="/provider/services">Edit services <ArrowRight size={15} /></Link><Link to="/provider/service-areas">Edit coverage <ArrowRight size={15} /></Link></div></Panel></div></div><ShopAddressPanel /><Panel title="Work portfolio" className="provider-portfolio-panel"><p className="provider-muted">Show examples of completed work. Uploaded images appear on your public provider profile.</p>{data.profile.portfolio.length ? <div className="provider-portfolio-grid">{data.profile.portfolio.map((item) => <article key={item.id}><a href={item.image} target="_blank" rel="noreferrer" aria-label={`Preview ${item.title}`}><img src={item.image} alt={item.title} /><span>Preview work</span></a><div><small>{item.category}</small><strong>{item.title}</strong><button type="button" disabled={busy} onClick={() => void run((id, name) => providerWorkspaceService.removePortfolioItem(id, name, item.id), 'Work sample removed.')}><Trash2 size={15} /> Remove</button></div></article>)}</div> : <Empty icon={ImageIcon} title="No work samples" detail="Add an example of the work you have done." />}<form className="provider-form provider-portfolio-form" onSubmit={(event) => void addWork(event)}><h3>Add work sample</h3><label>Project title<input required maxLength={70} value={portfolioTitle} onChange={(event) => setPortfolioTitle(event.target.value)} placeholder="e.g. Residential wiring" /></label><label>Service category<input required maxLength={50} value={portfolioCategory} onChange={(event) => setPortfolioCategory(event.target.value)} placeholder="e.g. Electrical" /></label><label className="provider-file-input">Work image<input type="file" accept="image/jpeg,image/png,image/webp" onChange={(event) => void selectWork(event)} /></label>{portfolioImage && <img className="provider-image-preview" src={portfolioImage} alt="New work sample preview" />}{fileError && <p className="provider-inline-warning" role="alert">{fileError}</p>}<button className="provider-button provider-button-primary" type="submit" disabled={busy || !portfolioImage}><Upload size={17} /> Add work</button></form></Panel></>
}

const PAYMONGO_CHECKOUT = 'https://checkout.paymongo.com/'

export function ProviderAccessPage() {
  const { data, busy, run } = useProviderWorkspace()
  const [searchParams] = useSearchParams()
  const [reference, setReference] = useState('')
  const [paying, setPaying] = useState(false)
  const [payError, setPayError] = useState('')
  const returned = searchParams.get('payment')
  const access = data.access
  const remaining = Math.max(0, access.limit - access.successfulClients)
  const percentage = Math.min(100, Math.round(access.successfulClients / access.limit * 100))
  const fee = access.activationFee !== null ? `₱${access.activationFee.toLocaleString('en-PH')}` : ''
  const manualPending = access.paymentStatus === 'pending' && access.paymentMethod !== 'paymongo'
  const onlinePending = access.paymentStatus === 'pending' && access.paymentMethod === 'paymongo'

  // Back from PayMongo: ask the server to check the payment now (the webhook may not have arrived yet).
  useEffect(() => {
    if (returned === 'success') void run(() => providerWorkspaceService.syncActivationCheckout())
    // Run once when the provider lands back here.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [returned])

  const submitReference = async (event: FormEvent) => {
    event.preventDefault()
    if (await run(() => providerWorkspaceService.submitActivationPayment(reference.trim()), 'Payment reference submitted for AYOS review.')) setReference('')
  }

  const payOnline = async () => {
    setPaying(true)
    setPayError('')
    try {
      const { checkoutUrl } = await providerWorkspaceService.startActivationCheckout()
      if (!checkoutUrl.startsWith(PAYMONGO_CHECKOUT)) throw new Error('We couldn’t open the payment page. Please try again.')
      window.location.assign(checkoutUrl)
    } catch (cause) {
      setPayError(cause instanceof Error ? cause.message : 'We couldn’t open the payment page. Please try again.')
      setPaying(false)
    }
  }

  const manualForm = <><div className="provider-payment-instructions">{access.activationPaymentInstructions}</div><form className="provider-form" onSubmit={event => void submitReference(event)}><label>Payment reference<input required minLength={4} maxLength={120} value={reference} onChange={event => setReference(event.target.value)} placeholder="Enter the transfer reference" /></label><button type="submit" className="provider-button" disabled={busy}>Submit reference <ArrowRight size={16} /></button></form><p className="provider-privacy-note"><ShieldCheck size={16} /> Do not enter bank login details, passwords or card numbers.</p></>

  // The payment card waits until it matters: the free quota is complete, a payment is waiting or was refused,
  // or the provider just came back from paying. Lifetime providers only see it to confirm a payment just made.
  const activationOffered = access.onlinePaymentsEnabled || access.activationPaymentsEnabled
  const showActivation = access.kind === 'lifetime'
    ? returned === 'success'
    : remaining === 0 || access.paymentStatus === 'pending' || access.paymentStatus === 'rejected' || returned !== null
  let activation: ReactNode
  if (access.kind === 'lifetime') {
    activation = returned === 'success'
      ? <div className="provider-quota-message is-success"><h3>Payment received</h3><p>Thank you! Lifetime access is active. New customer requests keep coming.</p></div>
      : <p className="provider-muted">Lifetime provider access is active on your account.</p>
  } else if (manualPending) {
    activation = <div className="provider-quota-message"><h3>Reference submitted</h3><p>Reference <strong>{access.paymentReference}</strong> is waiting for AYOS to verify it against the receiving account.</p></div>
  } else if (access.onlinePaymentsEnabled) {
    activation = <>
      {returned === 'success' && <div className="provider-quota-message" role="status"><h3>Confirming your payment</h3><p>PayMongo is confirming it. This page updates in a moment; you can also refresh it.</p></div>}
      {returned === 'cancelled' && <p className="provider-inline-warning" role="status">Payment cancelled. Nothing was charged. You can pay anytime.</p>}
      {access.paymentStatus === 'rejected' && <p className="provider-inline-warning">Your previous payment was not confirmed.{access.paymentNote ? <> Reason: {access.paymentNote}</> : null}</p>}
      <p className="provider-muted">Pay once and keep receiving new customers after your free clients. Pay with GCash, Maya or your bank app.</p>
      <button type="button" className="provider-button provider-button-primary provider-pay-button" onClick={() => void payOnline()} disabled={paying || busy}>{paying ? 'Opening secure payment…' : <>{onlinePending ? 'Continue payment' : `Pay ${fee}`} <ArrowRight size={16} /></>}</button>
      {payError && <p className="provider-inline-warning" role="alert">{payError}</p>}
      <p className="provider-privacy-note"><ShieldCheck size={16} /> Secure checkout by PayMongo. AYOS never sees your card or wallet details.</p>
      {access.activationPaymentsEnabled && <details className="provider-pay-other"><summary>Paid another way? Submit a reference</summary>{manualForm}</details>}
    </>
  } else if (access.activationPaymentsEnabled) {
    activation = <>
      {access.paymentStatus === 'rejected' && <p className="provider-inline-warning">Your previous reference was not confirmed.{access.paymentNote ? <> Reason: {access.paymentNote}</> : <> Check the payment details and submit a new reference.</>}</p>}
      <p className="provider-muted">Follow these verified manual payment instructions. AYOS will review the reference before enabling lifetime access.</p>
      {manualForm}
    </>
  } else {
    activation = <p className="provider-muted">Lifetime activation is not available right now. Your free provider access remains active.</p>
  }

  return <><Heading eyebrow="PROVIDER ACCESS" title="Quota & Access" description="Understand when new customer opportunities are available to you." /><div className={`provider-detail-grid${showActivation ? '' : ' is-single'}`}><Panel title={access.kind === 'lifetime' ? 'Lifetime provider access' : 'Free client access'} className="provider-access-panel">{access.kind === 'lifetime' ? <div className="provider-access-lifetime"><CheckCircle2 size={38} /><h3>Lifetime access active</h3><p>You can continue receiving standard customer opportunities.</p></div> : <><div className="provider-quota-number"><strong>{access.successfulClients} <span>/ {access.limit}</span></strong><p>Successfully completed clients</p></div><div className="provider-progress" role="progressbar" aria-label="Successful client quota" aria-valuenow={access.successfulClients} aria-valuemin={0} aria-valuemax={access.limit}><span style={{ width: `${percentage}%` }} /></div>{remaining === 0 ? <div className="provider-quota-message is-warning"><h3>New customer opportunities paused</h3><p>You’ve completed your free successful client quota. Your existing jobs, reviews, profile and customer account remain available.</p></div> : remaining === 1 ? <div className="provider-quota-message is-warning"><h3>Almost at your free client limit</h3><p>After your next successful client, new customer opportunities will pause until lifetime provider access is activated.</p></div> : <p className="provider-quota-message">{remaining} successful clients remaining before new opportunities pause.</p>}<p className="provider-muted">Only completed services confirmed by a customer count toward your quota.</p>{!showActivation && activationOffered && access.activationFee !== null && <p className="provider-muted">After {access.limit} clients you can activate lifetime access for {fee}.</p>}</>}</Panel>{showActivation && <div className="provider-detail-aside"><Panel title="Lifetime activation">{access.activationFee !== null && <div className="provider-activation-fee"><span>Activation fee</span><strong>{fee}</strong></div>}{activation}</Panel></div>}</div></>
}

const noticeIcons: Record<NotificationCategory, LucideIcon> = { request: ClipboardList, inbox: MessageCircle, notice: Megaphone }

export function ProviderNotifications() {
  const { data, busy, run } = useProviderWorkspace()
  const navigate = useNavigate()
  const [tab, setTab] = useState<NotificationTab>('all')
  const unread = data.notifications.filter((item) => !item.read).length
  const shown = inTab(data.notifications, tab)
  const emptyText = NOTIFICATION_TABS.find((item) => item.id === tab)?.empty ?? ''
  const openNote = async (id: string, href: string) => { if (await run((userId, name) => providerWorkspaceService.markNotificationRead(userId, name, id))) navigate(href) }
  // System updates (Notice cards) open in place to show the whole message; a second click closes them again.
  const [openNotes, setOpenNotes] = useState<Set<string>>(() => new Set())
  const toggleNote = (id: string, read: boolean) => {
    setOpenNotes((current) => { const next = new Set(current); if (next.has(id)) next.delete(id); else next.add(id); return next })
    if (!read) void run((userId, name) => providerWorkspaceService.markNotificationRead(userId, name, id))
  }
  return <><Heading eyebrow="WORKSPACE UPDATES" title="Notifications" description="Important customer, job and access updates in one place." action={unread > 0 && <button type="button" className="provider-button" disabled={busy} onClick={() => void run((id, name) => providerWorkspaceService.markAllNotificationsRead(id, name), 'All notifications marked as read.')}>Mark all as read</button>} />
    {/* The tabs sit at the top right of the list; a red dot marks every tab with something unread. */}
    <div className="provider-notice-toolbar"><NotificationTabs active={tab} onChange={setTab} unread={unreadTabs(data.notifications, (item) => !item.read)} /></div>
    {shown.length ? <Panel><div className="provider-notification-list">{shown.map((item) => {
      const Icon = noticeIcons[item.category] ?? Bell
      if (item.category === 'notice') {
        const open = openNotes.has(item.id)
        // Open, the message sits under the button, not inside it, so a link in it can be used on its own.
        return <div key={item.id} className={`provider-note${open ? ' is-open' : ''}${!item.read ? ' is-unread' : ''}`}><button type="button" className={`is-notice${open ? ' is-open' : ''}${!item.read ? ' is-unread' : ''}`} aria-expanded={open} aria-controls={`note-${item.id}`} onClick={() => toggleNote(item.id, item.read)}><span className="provider-list-icon"><Icon size={19} /></span><span><strong>{item.title}</strong>{!open && <small id={`note-${item.id}`}>{item.detail}</small>}<time>{dateTime(item.createdAt)}</time></span>{!item.read && <i aria-label="Unread" />}<ChevronDown className="provider-note-chevron" size={17} aria-hidden="true" /></button>{open && <p id={`note-${item.id}`}><LinkedText text={item.detail} /></p>}</div>
      }
      return <button type="button" key={item.id} className={!item.read ? 'is-unread' : ''} disabled={busy} onClick={() => void openNote(item.id, item.href)}><span className="provider-list-icon"><Icon size={19} /></span><span><strong>{item.title}</strong><small>{item.detail}</small><time>{dateTime(item.createdAt)}</time></span>{!item.read && <i aria-label="Unread" />}<ArrowRight size={17} aria-hidden="true" /></button>
    })}</div></Panel> : <Panel><Empty icon={Bell} title={tab === 'all' ? 'You’re all caught up' : 'Nothing here yet'} detail={emptyText} /></Panel>}</>
}
