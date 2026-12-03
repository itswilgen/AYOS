<?php

namespace App\Http\Controllers;

use App\Actions\Fortify\CreateNewUser;
use App\Models\User;
use App\Notifications\AccountAlreadyExists;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Creating an account with an email and password.
 *
 * Replaces Fortify's own /register, which signs the new person in. Being signed in (or not) would tell a stranger
 * whether an email already has an account, so everyone gets the same answer and signs in after opening the email.
 */
class RegisterController extends Controller
{
    public function __invoke(Request $request, CreateNewUser $creator): JsonResponse
    {
        // People never see this field; bots fill in every field they find. They get the usual answer and nothing happens.
        // Its name is one browsers and password managers never fill in by themselves.
        if (filled($request->input('extra_details'))) {
            return $this->answer();
        }

        $email = $request->input('email');
        $input = [...$request->all(), 'email' => is_string($email) ? Str::lower(trim($email)) : $email];

        try {
            $user = $creator->create($input);
        } catch (UniqueConstraintViolationException) {
            $this->tellTheOwner($input['email']);

            return $this->answer();
        }
        event(new Registered($user));

        return $this->answer();
    }

    /** The owner hears about it at most once an hour, so nobody can use this to fill their inbox. */
    private function tellTheOwner(string $email): void
    {
        $owner = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();
        if ($owner && Cache::add('account-exists-notice:'.$owner->id, true, now()->addHour())) {
            $owner->notifyLater(new AccountAlreadyExists);
        }
    }

    private function answer(): JsonResponse
    {
        return response()->json(['message' => 'Check your inbox to finish creating your account.'], JsonResponse::HTTP_CREATED);
    }
}
