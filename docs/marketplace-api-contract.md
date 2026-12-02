# AYOS marketplace frontend API handoff

The authenticated home currently uses typed services as its UI boundary. Profile and saved locations already call the Laravel endpoints below. Categories, provider discovery, requests, and notifications return isolated sample data until the corresponding marketplace API is available.

## Existing endpoints used by the frontend

### `GET /api/me/profile` and `PATCH /api/me/profile`

- The GET response is a Laravel resource with `data: { id, name, display_name, email, email_verified, mobile_number }`.
- PATCH sends `{ name, display_name }` and returns the updated resource.
- The profile page shows a loading state, a retryable connection error, and a saved confirmation. Email and mobile stay read-only until supported update flows exist.

### `GET /api/me/service-locations`

- Returns `data: ServiceLocationSummary[]`, sorted with the default location first.
- Each item includes `id`, `label`, `is_default`, region/province/city/barangay codes and names, and the saved address fields.
- The home shows only the location label, barangay, city, and province. It never prints the street address.

### `POST /api/me/service-locations`, `PUT /api/me/service-locations/{id}`, `DELETE /api/me/service-locations/{id}`, and `POST /api/me/service-locations/{id}/default`

- Create/update sends `label`, `region_code`, optional `province_code`, `city_municipality_code`, `barangay_code`, `address_line`, optional `landmark` and `postal_code`, and `is_default`.
- Create/update return `data: ServiceLocationSummary`; delete returns `204`; default selection returns the updated resource.
- Region references use `GET /api/locations/regions`, then the existing region/province/city/barangay reference routes. Each lookup returns `data: LocationOption[]`.
- The form shows inline validation feedback; the list has loading, empty, retry, save, default, and delete states.

## Proposed marketplace endpoints

The response shapes below are frontend expectations, not existing server routes. Keep the service interfaces stable and replace the sample adapters in `src/services/home.service.ts` when backend contracts are agreed.

### `GET /api/services`

- Expected response: `{ data: ServiceCategory[] }`, where a category has `id`, `slug`, `name`, `shortDescription`, and an optional icon key.
- Query: none initially; later may support active/featured filters.
- Loading: show a compact section placeholder. Empty/error: show a retry action.

### `GET /api/providers/search?service={query}&location_id={id}`

- Expected response: `{ data: ProviderSummary[] }` with display name, service categories, broad service-area label, optional rating/review counts, completed-service count, verification status, and availability.
- Search input is a service/category phrase; `location_id` must refer to one of the signed-in user’s saved service locations.
- Empty: explain that no providers match and let the customer choose another service or location. Error: preserve the current filters and offer retry.
- Do not return private street addresses or unsupported license/guarantee claims in provider previews.

### `GET /api/me/requests?status=active`

- Expected response: `{ data: ServiceRequestSummary[] }` with request id, service name, status, broad location label, and last-updated timestamp.
- Empty: “No service requests yet.” Loading/error states remain localized to the activity section.

### `GET /api/me/notifications`

- Expected response: `{ data: NotificationSummary[] }` with id, title, description, created timestamp, and unread state.
- Empty: show “You’re all caught up.” The bell count should only reflect server-provided unread items.

### `PUT /api/admin/account/password`

- Purpose: the signed-in administrator changes their own password from the admin console's "Password & sign-in" page **without entering the current password**. To make up for the missing check, every successful change emails the admin. The customer route `PUT /api/account/password` and `ChangePasswordRequest` stay unchanged and still require `current_password`.
- Body: `{ password: string, password_confirmation: string }`. There is no `current_password` field; if a client sends one, it is ignored.
- Expected response: `200 { message: "Password updated. Other devices were signed out." }`.
- Validation (`422 { message, errors }`), in a new Form Request:
  - `password` is required, a string, at least 12 characters (`Password::min(12)`, matching the customer rule) and `confirmed`.
  - If `password` matches the admin's current password (`Hash::check`), return the error on `password`: "Choose a new password that is different from your current one."
- Authorization: register the route inside the existing admin group (`auth:sanctum`, `verified`, `account.active`, `admin`, prefix `admin`) with `throttle:6,1` and **no** `admin.permission:*` middleware, because every administrator manages their own sign-in. A non-admin gets `403`, a guest gets `401`, and too many attempts gets `429`. The route acts only on `$request->user()` and never takes a user id.
- Side effects, same as `AccountSecurityController::updatePassword`:
  - Save the hashed password.
  - Delete the user's other rows in the sessions table.
  - Rotate the remember token.
  - Regenerate the current session.
  - Record `PASSWORD_CHANGED` through `SecurityAuditLogger`.
- Email alert (new): after the password is saved, send a mail notification (`App\Notifications\AdminPasswordChanged`) to the admin's own account email.
  - Subject: "Your AYOS admin password was changed".
  - Body: the date and time of the change (Asia/Manila), the request's IP address and a short device description (iPhone, Mac, Windows PC, etc.), and "If this wasn't you, reset your password from the sign-in page right away and contact the AYOS operations team."
  - Never include the password or any token.
  - If sending fails, log the error and still return `200`: the change already happened, and a mail outage must not break it.
- UI states (admin "Password & sign-in" page; the frontend for this is already in the working tree):
  - Fields: "New password" and "Confirm new password" only.
  - Loading: the button reads "Updating…" and is disabled.
  - Success: show the success message and clear the form.
  - Errors: `422` field errors appear under their fields, and any other field's error appears above the button. `429` shows "Too many attempts. Wait a minute, then try again." `404` (route not deployed) shows "Password changes aren’t available right now. Please try again later."

### `POST /api/admin/administrators`

- Purpose: a super admin or administrator creates another administrator account from the admin console's "Admin security" section, choosing its first password and sharing it privately.
- Permission: `admins.manage`, granted to the `super_admin` and `admin` roles (migration `add_admins_manage_permission`). Other admins get `403`. Limited to 10 requests a minute (`429`).
- Body: `{ name, email, mobile_number, role, password, password_confirmation }`.
- Validation (`422 { message, errors }`, `Admin\CreateAdministratorRequest`):
  - `email` is trimmed and lowercased, then must be unique: "An AYOS account already uses this email."
  - `mobile_number` has spaces, dots, dashes and brackets removed, then must match `^\+?[0-9]{7,32}$`: "Enter a valid mobile number, like +63 917 123 4567."
  - `role` must be one the creator may assign. Only a super admin may assign `super_admin`; an administrator may assign `admin`, `moderator` or `support`.
  - `password` uses the registration rules: at least 12 characters, at least one symbol, `confirmed`.
- Side effects: the account is created with a verified email (the creator vouches for it, as with `ayos:bootstrap-admin`), the role is attached with `assigned_by` set to the creator, and `ADMIN_ACCOUNT_CREATED` is recorded for the creator with `{ target_user_id, role }`.
- Response: `201 { data: { id, name, email, role } }`.
- `GET /api/admin/security` now also returns `assignableRoles: { slug, name }[]`: the roles the signed-in admin may assign, or an empty list without `admins.manage`. The console shows "Add administrator" only when the list isn't empty.

### Platform notices in the notification bell (`POST /api/admin/notices`, `PUT /api/admin/notices/{id}`)

- The first time a notice is saved as published (`is_active: true`), `PlatformNoticeBroadcaster` adds it to:
  - the customer bell (`customer_notifications`, `href: "/home"`) of every user whose `status` is `active`, and
  - the workspace bell (`provider_notifications`, `href: "/provider/notifications"`) of every `approved` provider.
- `platform_notices.notified_at` records the send. Editing a published notice, or unpublishing and publishing it again, doesn't notify anyone a second time. Drafts notify nobody until they're published.
- The bell's title and detail columns are shorter than a notice, so the title is cut to 100 characters and the body to 240, each ending in "…". The bell is the only place users see notices; the site no longer shows a banner above the header.
- Users who sign up after a notice was sent don't get it.

### Repeat bookings (`GET /api/customer/requests`, `POST /api/customer/requests`) — Phase 2 "Book again"

- `POST /api/customer/requests` takes no new field. The server sets `service_requests.repeat_of_request_id` when the customer already has a **completed** job with the same provider (the most recently completed one). It is never read from the client, so the count is honest however the customer reached the form. An accepted or unfinished job does not count.
- `GET /api/customer/requests` items now also return `completed_at` (UTC, null until the customer confirms the job), `review_rating` (1–5, null without a review) and `repeat_of` (the earlier request id, or null). Items are ordered newest first, ties broken by id.
- Home builds "Book again" from these items: providers with a completed job, newest first, once each, up to 4. "Request again" opens `/services/request/{providerId}?service={name}&again=1`, which preselects the service and shows the "Book again" heading.
- Measuring the Phase 2 gate: `select count(*) filter (where repeat_of_request_id is not null) * 1.0 / count(*) from service_requests` gives the share of repeat bookings.

### Moving a scheduled visit (reschedule) — Phase 2

- Customer: `POST /api/customer/jobs/{jobId}/reschedule` `{ proposedAt, reason? }` → `201`; `POST /api/customer/jobs/{jobId}/reschedule/{accept|decline|withdraw}` → `200`.
- Provider: the same paths under `/api/provider/jobs/{jobId}/…`, returning the provider workspace. Registered before the catch-all `/provider/jobs/{jobId}/{action}` route.
- Rules (in `App\Services\JobReschedules`): only a `scheduled` job (before work starts); one open request per job (also a partial unique index); `proposedAt` must be in the future and differ from the current time; `reason` ≤ 240 characters. Only the other side may accept or decline (`403` otherwise); only the asker may withdraw. The old time stands until a request is accepted. Starting work or cancelling the booking closes an open request (`cancelled`). Rows stay as history in `job_reschedule_requests`.
- Each step notifies the other side in-app and adds a note to their chat; an accepted time re-sends the customer's "Visit scheduled" email with the new time.
- Reads: `GET /api/customer/requests` items add `scheduled_at`, `reschedule_by`, `reschedule_at`, `reschedule_reason`; provider workspace jobs add `reschedule: { requestedBy, proposedAt, reason } | null`.
- Times: the database stores UTC without a zone. The frontend reads every request/job time through `src/lib/time/api-time.ts` (`apiTime`), which treats such values as UTC.

### Price guide ("From ₱…") — Phase 2

- `provider_services.starting_price`: optional, whole pesos, 50–500,000. Empty means the price depends on the job.
- Providers set it with `POST /api/provider/services` and `PUT /api/provider/services/{id}` (`startingPrice`, nullable integer); the workspace returns `services[].startingPrice`.
- Customers read it in `GET /api/providers/{id}` (`services[].startingPrice`) and `GET /api/providers` (`startingPrices`: service name → price, only services that have one).
- Search shows the price only for the service that was searched, never another service's price. The request form shows it as guidance: "The final price is agreed after they see the job."

### Saved providers — Phase 2

- `GET /api/customer/saved-providers` → `{ data: SavedProvider[] }`: the same card fields as search (`ProviderDirectory::summaries`) plus `acceptingRequests` and `savedAt`, newest first. Suspended or unapproved providers drop off the list; paused ones stay, with `acceptingRequests: false`.
- `PUT /api/customer/saved-providers/{providerId}` saves, `DELETE` removes. Both are idempotent (`200` every time). Refused: your own provider profile (`422`), an unknown or unapproved provider (`404`), more than 50 saved (`422`), guests (`401`). Limited to 30 a minute.
- `GET /api/providers/{id}` adds `isSaved`; `GET /api/providers` adds `saved` per provider for a signed-in customer.

### Service covers in search — Phase 2

- `GET /api/providers` adds two fields per provider:
  - `matchedService`: the provider's service the search matched (the `category`, or the first service name containing `q`). It is `null` without a search, or when only the provider's name matched.
  - `cover`: `{ image, service, fit, focusX, focusY } | null`. This is the matched service's **approved** cover. A pending or rejected cover is never sent, and another service's cover never stands in, so a plumbing search never shows an aircon photo. When `matchedService` is `null`, it is the first approved cover.
- The search card shows the cover, else the provider's profile photo, else their initials. The "From ₱…" price uses `matchedService`, so alias searches ("plumber" → Plumbing) also show the price.

### Live chat (Reverb) — Phase 2

- `POST /api/broadcasting/auth` (signed in, verified, active) authorizes private channels:
  - `private-user.{userId}`: only that user.
  - `private-conversation.{conversationId}`: the customer, and the provider while their profile is approved. Used only for `client-typing` whispers (`{ side }`), which are never stored.
- Event `conversation.updated` on both people's user channels: `{ conversationId, kind: "message" | "read", side, messageId }`. Ids only, never message text. Sent after the change is saved; if Reverb is unreachable the error is logged and the request still succeeds.
  - `message`: a new message (including booking notes, `side: "system"`). The page loads it with `GET …/messages?after={lastId}`.
  - `read`: `side` read up to `messageId`. Sent only when the read position moves.
- `GET …/conversations/{id}/messages` adds `conversation.seenUpTo`: the newest message id the other side has read ("Seen" receipt).
- Polling stays as the fallback: open thread 5 s, inbox 20 s, badges 45 s while the socket is down; 60 s, 90 s and 180 s while it is up.

### Engagement gate on the admin dashboard — Phase 2

- `GET /api/admin/dashboard` (permission `dashboard.view`) adds `gate`, computed by `App\Services\GateStats`:
  - `days` (30) and `minSample` (5).
  - `repeatBookings`: `{ requests, repeats, rate, previousRate, trend }` — requests sent in the last 30 days, how many were repeat bookings (`repeat_of_request_id` set by the server), the rate in %, and the rate for the 30 days before.
  - `acceptSpeed`: `{ accepted, medianMinutes, previousMedianMinutes, waiting, trend }` — the median minutes from "request sent" to "accepted" for requests accepted in the period (accepting creates the job in the same step, so `provider_jobs.created_at` is the accept time), and how many requests are still `new` now.
  - `trend` is `better`, `worse` or `same`, or `null` when either period has fewer than `minSample` requests (or acceptances). For repeat bookings higher is better; for accept speed lower is better. With no data at all, `rate` and `medianMinutes` are `null`, not 0.

### Live account signals, application results and visit reminders

- **`account.updated`** on `private-user.{id}` carries only `{ "kind": "notifications" | "covers" }`. `notifications`: the account has a new customer or provider notification, so an open page loads its list again. `covers`: sent to active admins with `listings.manage` when the covers waiting for review change. If Reverb is down, pages check on a timer (every minute).
- **`GET /api/admin/pending-covers`** (`listings.manage`) → `{ "data": { "count": 2 } }`: covers waiting for review.
- **`POST /api/admin/provider-applications/{providerId}/decision`** also puts the result in the applicant's customer bell (`href: "/provider"`), with `Note from AYOS: …` when the admin wrote one.
- **`GET /api/provider/workspace`** has `applicationNote` (the admin's note) while the application is `rejected` or `needs_changes`. In both states `POST /api/provider/apply` sends the application again and it goes back to `pending`; in every other state with a profile it answers 409.
- **Visit reminders** (`php artisan ayos:visit-reminders`, every 5 minutes in the `scheduler` container, Manila time): from 7 AM on the day of a scheduled visit that is still ahead, and once from 7 AM the next morning if the job is still `scheduled` or `in_progress`. `job_visit_reminders` makes each one go out once per visit time.

### Home service and shop visits

- Each provider service is done at the client's home (`homeService`), at the provider's shop (`shopVisit`), or both; at least one. `POST/PUT /api/provider/services` takes both as optional booleans (a new service starts as home service; fields left out keep their value). `shopVisit` needs a shop address first (422).
- `PUT /api/provider/shop` `{ region, province, city, barangay, addressLine }` saves the one shop address (street line encrypted). The workspace returns it as `profile.shop`.
- Public: provider summaries have `serviceModes` (`{ "Plumbing": { "home": true, "shop": true } }`) and `shopArea` (barangay and city, only while a service offers shop visits). The public profile has `homeService` / `shopVisit` per service and `shopArea`. **The exact address is never public.**
- `POST /api/customer/requests` takes `serviceMode` (`home` by default, or `shop`). It must be an option of that service (422). `shop`: `serviceLocationId` is ignored and never stored, and the service area isn't checked. `home`: as before.
- `GET /api/customer/requests` has `service_mode`, `shop_area`, and `shop_address` (exact, only once the provider accepted, and not after a cancellation).
- Search finds a provider by service area for home service, and by the shop's city for shop visits. A shop-only provider needs no service area.
