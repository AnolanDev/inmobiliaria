<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a new user (used by the users:create command;
     * public registration is disabled).
     *
     * @param  array<string, string>  $input
     */
    public function create(#[\SensitiveParameter] array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'role' => ['required', Rule::enum(Role::class)],
            'password' => $this->passwordRules(),
        ])->validate();

        // Role is not mass assignable on purpose (profile updates use fill()).
        return User::query()->forceCreate([
            'name' => $input['name'],
            'email' => $input['email'],
            'role' => Role::from($input['role']),
            'password' => $input['password'],
        ]);
    }
}
