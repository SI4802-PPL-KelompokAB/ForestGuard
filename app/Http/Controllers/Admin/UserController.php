<?php

// PBI-03: Bagian kode yang mendukung manajemen pengguna dan RBAC.

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\CreateManagedUser;
use App\Actions\Admin\RestoreManagedUser;
use App\Actions\Admin\SoftDeleteManagedUser;
use App\Actions\Admin\UpdateManagedUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DestroyUserRequest;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $peran = $request->string('peran')->toString();
        $status = $request->string('status')->toString();
        $q = $request->string('q')->trim()->toString();

        $users = $this->buildUserQuery($peran, $status, $q)
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'peran' => $peran,
            'status' => $status,
            'q' => $q,
        ]);
    }

    private function buildUserQuery(string $peran, string $status, string $q): \Illuminate\Database\Eloquent\Builder
    {
        $query = User::query();

        $this->applyRoleFilter($query, $peran);
        $this->applyStatusFilter($query, $status);
        $this->applySearchFilter($query, $q);

        return $query;
    }

    private function applyRoleFilter(\Illuminate\Database\Eloquent\Builder $query, string $peran): void
    {
        if (in_array($peran, [Role::ADMIN, Role::RANGER, Role::CITIZEN], true)) {
            $query->whereHas('role', fn ($roleQuery) => $roleQuery->where('name', $peran));
        }
    }

    private function applyStatusFilter(\Illuminate\Database\Eloquent\Builder $query, string $status): void
    {
        match ($status) {
            'terhapus' => $query->onlyTrashed(),
            'aktif' => $query->where('is_active', true),
            'nonaktif' => $query->where('is_active', false),
            default => null,
        };
    }

    private function applySearchFilter(\Illuminate\Database\Eloquent\Builder $query, string $q): void
    {
        if ($q !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $query->where(function ($query) use ($like): void {
                $query->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like);
            });
        }
    }

    public function create(): View
    {
        return view('admin.users.create', [
            'roles' => Role::options(),
        ]);
    }

    public function store(StoreUserRequest $request, CreateManagedUser $createManagedUser): RedirectResponse
    {
        $result = $createManagedUser->handle($request);

        if (! $result['email_sent']) {
            return redirect()
                ->route('admin.users.index')
                ->with('status', 'Akun berhasil dibuat.')
                ->with('warning', 'Email kata sandi gagal dikirim. Silakan tetapkan kata sandi manual melalui menu Ubah.');
        }

        return redirect()
            ->route('admin.users.index')
            ->with('status', 'Akun berhasil dibuat. Kata sandi sementara telah dikirim ke email.');
    }

    public function edit(User $user): View
    {
        return view('admin.users.edit', [
            'managedUser' => $user,
            'roles' => Role::options(),
        ]);
    }

    public function update(UpdateUserRequest $request, User $user, UpdateManagedUser $updateManagedUser): RedirectResponse
    {
        $updateManagedUser->handle($request, $user);

        return redirect()
            ->route('admin.users.index')
            ->with('status', 'Pengguna berhasil diperbarui.');
    }

    public function destroy(DestroyUserRequest $request, User $user, SoftDeleteManagedUser $softDeleteManagedUser): RedirectResponse
    {
        $softDeleteManagedUser->handle($request->user(), $user);

        return redirect()
            ->route('admin.users.index')
            ->with('status', 'Pengguna berhasil dihapus.');
    }

    public function restore(User $user, RestoreManagedUser $restoreManagedUser): RedirectResponse
    {
        $restoreManagedUser->handle($user);

        return redirect()
            ->route('admin.users.index', ['status' => 'terhapus'])
            ->with('status', 'Pengguna berhasil dipulihkan.');
    }
}
