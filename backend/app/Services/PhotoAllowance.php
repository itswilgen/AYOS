<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * How many request and chat photos one account may keep on the server in total, so one account can't fill the disk.
 * Portfolio photos, service covers, documents and dispute evidence have their own, smaller limits.
 */
class PhotoAllowance
{
    public function ensureRoomFor(int $photos, int $userId, string $field): void
    {
        if ($photos < 1) {
            return;
        }
        $kept = DB::table('conversation_messages')->where('sender_id', $userId)->whereNotNull('image_path')->count()
            + DB::table('service_request_photos as p')->join('service_requests as r', 'r.id', '=', 'p.service_request_id')->where('r.customer_id', $userId)->count();

        if ($kept + $photos > (int) config('filesystems.photos_per_account')) {
            throw ValidationException::withMessages([$field => 'Your account has reached its photo limit. You can still send this without a photo, or contact AYOS.']);
        }
    }
}
