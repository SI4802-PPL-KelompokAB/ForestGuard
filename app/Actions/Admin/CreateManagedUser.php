<?php

// PBI-03: Bagian kode yang mendukung manajemen pengguna dan RBAC.

namespace App\Actions\Admin;

use App\Http\Requests\Admin\StoreUserRequest;
use App\Mail\TemporaryPasswordMail;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class CreateManagedUser
{
    /**
     * @return array{user: User, email_sent: bool, temporary_password: string}
     */
    public function handle(StoreUserRequest $request): array
    {
        $roleId = $this->resolveRoleId($request);
        $plainPassword = $this->generateTemporaryPassword();
        
        $user = $this->createUserInTransaction($request, $roleId, $plainPassword);
        $emailSent = $this->sendTemporaryPasswordEmail($user, $plainPassword);

        return $this->buildResponse($user, $emailSent, $plainPassword);
    }

    private function resolveRoleId(StoreUserRequest $request): int
    {
        return Role::query()
            ->where('name', $request->validated('role'))
            ->value('id');
    }

    private function generateTemporaryPassword(): string
    {
        return Str::password(12);
    }

    private function createUserInTransaction(StoreUserRequest $request, int $roleId, string $plainPassword): User
    {
        return DB::transaction(function () use ($request, $roleId, $plainPassword): User {
            $user = new User;
            $user->fill($request->safe()->only(['name', 'email']));
            $user->password = $plainPassword;
            $user->role_id = $roleId;
            $user->is_active = true;
            $user->save();

            return $user;
        });
    }

    private function sendTemporaryPasswordEmail(User $user, string $plainPassword): bool
    {
        try {
            Mail::to($user->email)->send(new TemporaryPasswordMail($user, $plainPassword));
            
            return true;
        } catch (Throwable $e) {
            $this->logEmailFailure($user, $e);
            
            return false;
        }
    }

    private function logEmailFailure(User $user, Throwable $e): void
    {
        Log::error('Gagal mengirim email kata sandi sementara untuk pengguna ID '.$user->id.': '.$e->getMessage(), [
            'exception' => $e,
            'user_id' => $user->id,
            'email' => $user->email,
        ]);
    }

    /**
     * @return array{user: User, email_sent: bool, temporary_password: string}
     */
    private function buildResponse(User $user, bool $emailSent, string $plainPassword): array
    {
        return [
            'user' => $user,
            'email_sent' => $emailSent,
            'temporary_password' => $plainPassword,
        ];
    }
}
