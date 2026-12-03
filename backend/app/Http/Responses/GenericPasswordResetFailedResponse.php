<?php

namespace App\Http\Responses;

use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse;

/**
 * One message for an unknown email and for a wrong or old link, so the reset form can't be used to test emails.
 */
class GenericPasswordResetFailedResponse implements FailedPasswordResetResponse
{
    public function __construct(string $status) {}

    public function toResponse($request): never
    {
        throw ValidationException::withMessages(['password' => 'This reset link is invalid or has expired. Please ask for a new one.']);
    }
}
