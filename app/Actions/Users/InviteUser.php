<?php

namespace App\Actions\Users;

use App\Concerns\ProfileValidationRules;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates a user without a password and e-mails them a link to set it.
 * Used by the panel and by the users:invite command.
 */
class InviteUser
{
    use ProfileValidationRules;

    public function __construct(private SendUserInvitation $sendInvitation) {}

    /**
     * @param  array{name?: mixed, email?: mixed, role?: mixed}  $input
     *
     * @throws ValidationException
     */
    public function handle(array $input): User
    {
        if (is_string($input['email'] ?? null) && config('fortify.lowercase_usernames')) {
            $input['email'] = Str::lower($input['email']);
        }

        /** @var array{name: string, email: string, role: string} $validated */
        $validated = Validator::make($input, [
            ...$this->profileRules(),
            'role' => ['required', Rule::enum(Role::class)],
        ])->validate();

        // Role is not mass assignable on purpose (profile updates use fill()).
        $user = User::query()->forceCreate([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => Role::from($validated['role']),
            'password' => null,
        ]);

        $this->sendInvitation->handle($user);

        return $user;
    }
}
