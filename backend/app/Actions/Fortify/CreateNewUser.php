<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Rules\PermanentEmail;
use App\Services\PlatformSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * Validate and create a newly registered user. A taken email is not a validation error (that would tell a
     * stranger who has an account): the database refuses it, and RegisterController answers as usual.
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function create(array $input): User
    {
        abort_unless(app(PlatformSettings::class)->get('registrations_enabled', true), 503, 'New account registration is temporarily unavailable.');

        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                new PermanentEmail,
            ],
            'mobile_number' => ['required', 'string', 'max:32', 'regex:/^\\+?[0-9().\\s-]{7,32}$/'],
            'terms_accepted' => ['accepted'],
            'password' => $this->passwordRules(),
        ])->validate();

        // The password is hashed before the email is looked up, so both answers take about the same time.
        $password = Hash::make($input['password']);

        return DB::transaction(function () use ($input, $password): User {
            $user = User::create([
                'name' => $input['name'],
                'email' => $input['email'],
                'mobile_number' => preg_replace('/[().\\s-]+/', '', $input['mobile_number']),
                'password' => $password,
            ]);
            $user->forceFill(['terms_accepted_at' => now()])->save();

            return $user;
        });
    }
}
