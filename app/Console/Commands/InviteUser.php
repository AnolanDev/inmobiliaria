<?php

namespace App\Console\Commands;

use App\Actions\Users\InviteUser as InviteUserAction;
use App\Enums\Role;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/**
 * Non-interactive on purpose: it can run from a one-off cron job when the
 * hosting has no terminal. No password is ever typed: the user sets it from
 * the e-mailed link.
 */
#[Signature('users:invite {email : E-mail address of the new user} {--role= : admin, editor or advisor} {--name= : Full name}')]
#[Description('Invite a user by e-mail; they set their own password from the link')]
class InviteUser extends Command
{
    public function handle(InviteUserAction $inviteUser): int
    {
        try {
            $user = $inviteUser->handle([
                'name' => $this->option('name'),
                'email' => $this->argument('email'),
                'role' => $this->option('role'),
            ]);
        } catch (ValidationException $exception) {
            foreach ($exception->validator->errors()->all() as $message) {
                $this->components->error($message);
            }

            $this->components->info(__('Valid roles: :roles', ['roles' => implode(', ', array_column(Role::cases(), 'value'))]));

            return self::FAILURE;
        }

        $this->components->info(__('Invitation sent to :email.', ['email' => $user->email]));

        return self::SUCCESS;
    }
}
