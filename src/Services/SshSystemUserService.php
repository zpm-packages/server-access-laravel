<?php

namespace ZPMPackages\LaravelSshManagement\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class SshSystemUserService
{
    public function __construct(
        protected SshManagerResolver $managerResolver,
    ) {}

    /**
     * @return string[]
     */
    public function currentSystemManagerCandidates(): array
    {
        return $this->managerResolver->listCurrentSystemUsernames();
    }

    public function defaultCurrentSystemManagerUsername(): ?string
    {
        return $this->managerResolver->currentServerModel()?->getAttribute('manager_username')
            ?? $this->managerResolver->defaultCurrentSystemUsername();
    }

    public function changeCurrentSystemManagerUser(Model $server, string $managerUsername, string $password): Model
    {
        if (! (bool) $server->getAttribute('is_current_system')) {
            throw ValidationException::withMessages([
                'manager_username' => 'Manager user verification is only available for the current system.',
            ]);
        }

        if (! $this->managerResolver->forServer($server)->verifyUserPassword($managerUsername, $password)) {
            throw ValidationException::withMessages([
                'password' => 'The selected OS user password could not be verified.',
            ]);
        }

        $server->forceFill([
            'manager_username' => $managerUsername,
        ])->save();

        return $server->refresh();
    }

    public function updateUserPassword(Model $user, string $newPassword): void
    {
        $server = $user->sshServer;

        if (
            $server !== null
            && $server->getAttribute('manager_username') === $user->getAttribute('username')
            && ! config('ssh-management.allow_manager_password_update', false)
        ) {
            throw ValidationException::withMessages([
                'new_password' => 'manager user password can only be changed from within server terminal.',
            ]);
        }

        $this->managerResolver->forServer($server)->updateUserPassword((string) $user->getAttribute('username'), $newPassword);
    }
}