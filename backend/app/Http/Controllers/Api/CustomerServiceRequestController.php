<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AccountSignals;
use App\Services\Conversations;
use App\Services\PhotoAllowance;
use App\Services\PlatformSettings;
use App\Services\ProviderDirectory;
use App\Services\ProviderShops;
use App\Services\ProviderWorkspace;
use App\Services\PublicImageStore;
use App\Services\ServiceAreaCoverage;
use App\Services\ServiceEmails;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Throwable;

class CustomerServiceRequestController extends Controller
{
    public function __construct(private ProviderWorkspace $workspace, private PlatformSettings $settings, private ProviderDirectory $directory, private Conversations $conversations, private ServiceEmails $emails, private ProviderShops $shops, private PublicImageStore $images, private PhotoAllowance $allowance, private ServiceAreaCoverage $coverage, private AccountSignals $signals) {}

    public function providers(Request $request): JsonResponse
    {
        abort_unless($this->settings->get('customer_requests_enabled', true), 503, 'Customer requests are temporarily unavailable.');
        $data = $request->validate(['category' => ['nullable', 'string', Rule::exists('service_categories', 'slug')],
            'cityCode' => ['nullable', 'string', Rule::exists('city_municipalities', 'code')], 'q' => ['nullable', 'string', 'max:80'],
            'providerId' => ['nullable', 'integer', Rule::exists('provider_profiles', 'id')]]);
        $query = DB::table('provider_profiles as p')->join('provider_services as s', 's.provider_profile_id', '=', 'p.id')
            ->join('service_categories as c', 'c.id', '=', 's.service_category_id')
            ->where('p.status', 'approved')->where('p.accepting_requests', true)->where('s.active', true)->where('s.is_visible', true)
            // Home service: the provider serves the city. Shop visit: the shop is in it.
            ->where(fn ($where) => $where
                ->where(fn ($home) => $home->where('s.home_service', true)->whereExists(fn ($areas) => $areas->selectRaw('1')->from('provider_service_areas as a')
                    ->whereColumn('a.provider_profile_id', 'p.id')->where('a.active', true)
                    ->when($data['cityCode'] ?? null, fn ($area, $city) => $this->coverage->whereCovers($area, $city))))
                ->orWhere(fn ($shop) => $shop->where('s.shop_visit', true)->whereNotNull('p.shop_city_code')
                    ->when($data['cityCode'] ?? null, fn ($in, $city) => $in->where('p.shop_city_code', $city))))
            ->select('p.id', 'p.display_name', 'p.bio', 'p.years_experience', 'p.photo_path', 'p.verified', 'p.access_kind')->distinct();
        if (isset($data['category'])) {
            $query->where('c.slug', $data['category']);
        }
        if (isset($data['providerId'])) {
            $query->where('p.id', $data['providerId']);
        }
        if (filled($data['q'] ?? null)) {
            $query->where(fn ($q) => $q->whereRaw('LOWER(c.name) LIKE ?', ['%'.mb_strtolower($data['q']).'%'])->orWhereRaw('LOWER(p.display_name) LIKE ?', ['%'.mb_strtolower($data['q']).'%']));
        }
        $providers = $query->limit(100)->get();
        ['reviews' => $reviews, 'completed' => $completed] = $this->directory->stats($providers->pluck('id')->all());
        $providers = $providers->filter(fn ($p) => $this->directory->withinFreeQuota((int) $p->id, $p->access_kind, $completed));
        $items = $this->directory->summaries($providers, $data['cityCode'] ?? null, $data['category'] ?? null, $data['q'] ?? null);
        // A signed-in customer sees which providers they saved.
        if ($viewer = $request->user('sanctum')) {
            $saved = DB::table('saved_providers')->where('user_id', $viewer->id)->whereIn('provider_profile_id', $providers->pluck('id'))->pluck('provider_profile_id')->flip();
            $items = $items->map(fn (array $item) => [...$item, 'saved' => $saved->has((int) $item['id'])]);
        }

        return response()->json(['data' => $this->directory->rankByTrust($items)]);
    }

    /**
     * A provider's public profile. `isOwnProfile` lets the owner preview it without offering to message or book themselves.
     */
    public function profile(Request $request, int $providerId): JsonResponse
    {
        abort_unless($this->settings->get('customer_requests_enabled', true), 503, 'Customer requests are temporarily unavailable.');
        $provider = DB::table('provider_profiles')->where('id', $providerId)->first();
        $profile = $provider ? $this->directory->profile($providerId, $this->workspace->canReceive($provider)) : null;
        abort_unless($profile, 404);

        $viewer = $request->user('sanctum');

        return response()->json(['data' => [...$profile, 'isOwnProfile' => $viewer?->id === $provider->user_id,
            'isSaved' => $viewer !== null && DB::table('saved_providers')->where('user_id', $viewer->id)->where('provider_profile_id', $provider->id)->exists()]]);
    }

    /**
     * More of a provider's reviews for the profile page, filtered by star rating and continued with `before`.
     */
    public function reviews(Request $request, int $providerId): JsonResponse
    {
        abort_unless($this->settings->get('customer_requests_enabled', true), 503, 'Customer requests are temporarily unavailable.');
        abort_unless(DB::table('provider_profiles')->where('id', $providerId)->where('status', 'approved')->exists(), 404);
        $data = $request->validate(['rating' => ['nullable', 'integer', 'between:1,5'], 'before' => ['nullable', 'integer', 'min:1']]);

        return response()->json($this->directory->reviews($providerId, $data['rating'] ?? null, $data['before'] ?? null));
    }

    /**
     * Approved service covers for the customer Home page, limited to providers serving the given city.
     */
    public function featuredServices(Request $request): JsonResponse
    {
        abort_unless($this->settings->get('customer_requests_enabled', true), 503, 'Customer requests are temporarily unavailable.');
        $data = $request->validate(['cityCode' => ['nullable', 'string', Rule::exists('city_municipalities', 'code')]]);

        return response()->json(['data' => $this->directory->featuredServices($data['cityCode'] ?? null)]);
    }

    public function index(Request $request): JsonResponse
    {
        $items = DB::table('service_requests as r')->join('provider_profiles as p', 'p.id', '=', 'r.provider_profile_id')
            ->join('service_categories as c', 'c.id', '=', 'r.service_category_id')
            ->leftJoin('provider_jobs as j', 'j.service_request_id', '=', 'r.id')
            ->leftJoin('provider_reviews as rv', 'rv.provider_job_id', '=', 'j.id')
            ->leftJoin('job_reschedule_requests as rs', fn ($join) => $join->on('rs.provider_job_id', '=', 'j.id')->where('rs.status', '=', 'pending'))
            ->where('r.customer_id', $request->user()->id)->orderByDesc('r.created_at')->orderByDesc('r.id')
            ->get(['r.id', 'r.description', 'r.preferred_at', 'r.status as request_status', 'r.created_at',
                'p.id as provider_id', 'p.display_name as provider_name', 'c.name as service', 'j.id as job_id', 'j.status as job_status', 'j.completed_at',
                'rv.id as review_id', 'rv.rating as review_rating', 'r.repeat_of_request_id as repeat_of', 'j.scheduled_at',
                'rs.requested_by as reschedule_by', 'rs.proposed_at as reschedule_at', 'rs.reason as reschedule_reason', 'r.service_mode']);
        $shops = $this->shops->forProviders($items->where('service_mode', 'shop')->pluck('provider_id')->unique()->values()->all());

        // The exact shop address only once the provider accepted (there is a job), and not after a cancellation.
        return response()->json(['data' => $items->map(function (object $item) use ($shops): array {
            $shop = $item->service_mode === 'shop' ? $shops->get($item->provider_id) : null;

            return [...(array) $item, 'shop_area' => $shop?->area,
                'shop_address' => $item->job_id && $item->job_status !== 'cancelled' ? $shop?->address : null];
        })]);
    }

    public function notifications(Request $request): JsonResponse
    {
        $items = DB::table('customer_notifications')->where('customer_id', $request->user()->id)->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get();

        return response()->json(['data' => $items->map(fn ($item) => [
            'id' => (string) $item->id, 'title' => $item->title, 'description' => $item->detail,
            'createdAtLabel' => $item->created_at, 'unread' => $item->read_at === null, 'href' => $item->href ?: '/my-requests', 'category' => $item->category,
        ])]);
    }

    public function readNotification(Request $request, int $notificationId): JsonResponse
    {
        abort_unless(DB::table('customer_notifications')->where('id', $notificationId)->where('customer_id', $request->user()->id)
            ->update(['read_at' => now(), 'updated_at' => now()]), 404);

        return $this->notifications($request);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($this->settings->get('customer_requests_enabled', true), 503, 'Customer requests are temporarily unavailable.');
        $data = $request->validate([
            'providerId' => ['required', 'integer', Rule::exists('provider_profiles', 'id')],
            'category' => ['required', 'string', Rule::exists('service_categories', 'slug')],
            // Where the work is done. A shop visit never takes the client's address, even if the page sends one.
            'serviceMode' => ['nullable', Rule::in(['home', 'shop'])],
            'serviceLocationId' => ['exclude_if:serviceMode,shop', 'required', 'integer'],
            'description' => ['required', 'string', 'min:10', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'preferredAt' => ['required', 'date', 'after:now'],
            'photos' => ['nullable', 'array', 'max:5'],
            'photos.*' => ['image', 'mimes:jpeg,png,webp', 'max:5120'],
        ]);
        $userId = $request->user()->id;
        $mode = $data['serviceMode'] ?? 'home';
        $location = $mode === 'home' ? DB::table('service_locations')->where('id', $data['serviceLocationId'])->where('user_id', $userId)->first() : null;
        abort_if($mode === 'home' && ! $location, 404);
        $category = DB::table('service_categories')->where('slug', $data['category'])->where('is_active', true)->first();
        abort_unless($category, 422, 'This service is currently unavailable.');
        $photos = array_values($data['photos'] ?? []);
        $this->allowance->ensureRoomFor(count($photos), $userId, 'photos');
        $stored = [];
        try {
            // Re-saved, so the GPS position a phone adds never reaches the provider.
            foreach ($photos as $photo) {
                $stored[] = $this->images->store($photo, 'service-requests', 'photos', 1600, 1600, 'local');
            }
            $requestId = DB::transaction(function () use ($data, $mode, $location, $category, $userId, $stored): int {
                $provider = DB::table('provider_profiles')->where('id', $data['providerId'])->lockForUpdate()->first();
                abort_unless($provider && $provider->user_id !== $userId, 404);
                abort_unless($this->workspace->canReceive($provider), 409, 'This provider is not receiving requests.');
                $service = DB::table('provider_services')->where('provider_profile_id', $provider->id)->where('service_category_id', $category->id)->where('active', true)->first();
                abort_unless($service, 422, 'This provider does not offer that service.');
                abort_unless($mode === 'shop' ? $service->shop_visit : $service->home_service, 422,
                    $mode === 'shop' ? 'This provider does not take shop visits for that service.' : 'This provider does that service only at the shop.');
                abort_unless($mode === 'shop' || $this->coverage->whereCovers(DB::table('provider_service_areas as a')->where('a.provider_profile_id', $provider->id), $location->city_municipality_code)
                    ->where('a.active', true)->where(fn ($q) => $q->whereNull('a.barangay_code')->orWhere('a.barangay_code', $location->barangay_code))->exists(), 422, 'This provider does not serve your selected location.');
                // A repeat booking: the customer already had a finished job with this provider. Decided here from the
                // job history (never from the client), so the count is right however the customer got to the form.
                $repeatOf = DB::table('service_requests as r')->join('provider_jobs as j', 'j.service_request_id', '=', 'r.id')
                    ->where('r.customer_id', $userId)->where('r.provider_profile_id', $provider->id)->where('j.status', 'completed')
                    ->orderByDesc('j.completed_at')->orderByDesc('r.id')->value('r.id');
                $id = DB::table('service_requests')->insertGetId([
                    'customer_id' => $userId, 'provider_profile_id' => $provider->id, 'repeat_of_request_id' => $repeatOf, 'service_category_id' => $category->id,
                    'service_mode' => $mode, 'service_location_id' => $location?->id, 'description' => trim($data['description']), 'notes' => trim($data['notes'] ?? ''),
                    'preferred_at' => $data['preferredAt'], 'status' => 'new', 'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->workspace->notify($provider->id, 'New customer request', $mode === 'shop' ? 'A customer wants to visit your shop for '.$category->name.'.' : 'A customer requested '.$category->name.'.', '/provider/requests/'.$id);
                foreach ($stored as $path) {
                    DB::table('service_request_photos')->insert(['service_request_id' => $id, 'image_path' => $path, 'created_at' => now(), 'updated_at' => now()]);
                }
                $this->conversations->note($userId, $provider->id, 'Request #'.$id.' sent for '.$category->name.'.');

                return $id;
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($stored);
            throw $exception;
        }
        $this->emails->newRequest($requestId);
        $this->signals->admins();

        return response()->json(['id' => $requestId, 'status' => 'new'], 201);
    }

    public function confirm(Request $request, int $jobId): JsonResponse
    {
        DB::transaction(function () use ($request, $jobId): void {
            $candidate = DB::table('provider_jobs')->where('id', $jobId)->where('customer_id', $request->user()->id)->first();
            abort_unless($candidate, 404);
            $profile = DB::table('provider_profiles')->where('id', $candidate->provider_profile_id)->lockForUpdate()->first();
            $job = DB::table('provider_jobs')->where('id', $jobId)->where('customer_id', $request->user()->id)->lockForUpdate()->first();
            abort_unless($job->status === 'provider_finished', 409, 'The provider must finish the work before you can confirm it.');
            DB::table('provider_jobs')->where('id', $jobId)->update(['status' => 'completed', 'completed_at' => now(), 'updated_at' => now()]);
            $this->workspace->notify($job->provider_profile_id, 'Service completed', 'Your customer confirmed the completed service.', '/provider/jobs/'.$jobId);
            $this->conversations->note($job->customer_id, $job->provider_profile_id, 'Request #'.$job->service_request_id.' completed.');
            if ($profile->access_kind === 'trial' && $this->workspace->completedCount($profile->id) >= $this->settings->get('free_successful_client_quota', 10)) {
                DB::table('provider_profiles')->where('id', $profile->id)->update(['accepting_requests' => false, 'updated_at' => now()]);
                $this->workspace->notify($profile->id, 'Free client quota complete', 'New requests are paused until lifetime access is activated.', '/provider/access');
            }
        });

        $this->emails->workConfirmed($jobId);

        return response()->json(['status' => 'completed']);
    }

    public function cancel(Request $request, int $jobId): JsonResponse
    {
        DB::transaction(function () use ($request, $jobId): void {
            $job = DB::table('provider_jobs')->where('id', $jobId)->where('customer_id', $request->user()->id)->lockForUpdate()->first();
            abort_unless($job, 404);
            abort_unless(in_array($job->status, ['accepted', 'scheduled'], true), 409, 'This job can no longer be cancelled online.');
            DB::table('provider_jobs')->where('id', $jobId)->update(['status' => 'cancelled', 'updated_at' => now()]);
            DB::table('job_reschedule_requests')->where('provider_job_id', $jobId)->where('status', 'pending')
                ->update(['status' => 'cancelled', 'responded_at' => now(), 'updated_at' => now()]);
            $this->workspace->notify($job->provider_profile_id, 'Job cancelled', 'A customer cancelled a booked service.', '/provider/jobs/'.$jobId);
            $this->conversations->note($job->customer_id, $job->provider_profile_id, 'Request #'.$job->service_request_id.' cancelled by the customer.');
        });

        $this->emails->bookingCancelled($jobId);

        return response()->json(['status' => 'cancelled']);
    }

    public function review(Request $request, int $jobId): JsonResponse
    {
        $data = $request->validate(['rating' => ['required', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:1000']]);
        DB::transaction(function () use ($request, $jobId, $data): void {
            $job = DB::table('provider_jobs')->where('id', $jobId)->where('customer_id', $request->user()->id)->lockForUpdate()->first();
            abort_unless($job, 404);
            abort_unless($job->status === 'completed', 409, 'Reviews are available after completion.');
            abort_if(DB::table('provider_reviews')->where('provider_job_id', $jobId)->exists(), 409, 'You have already reviewed this service.');
            DB::table('provider_reviews')->insert(['provider_job_id' => $jobId, 'provider_profile_id' => $job->provider_profile_id,
                'customer_id' => $request->user()->id, 'rating' => $data['rating'], 'comment' => trim($data['comment'] ?? ''),
                'created_at' => now(), 'updated_at' => now()]);
            $this->workspace->notify($job->provider_profile_id, 'New customer review', 'A customer reviewed your completed service.', '/provider/reviews');
            $this->signals->admins();
        });

        $this->emails->reviewed($jobId, (int) $data['rating']);

        return response()->json(['status' => 'reviewed'], 201);
    }
}
