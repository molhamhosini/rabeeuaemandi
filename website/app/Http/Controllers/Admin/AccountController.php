<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Control panel accounts. The owner (no branch) sees everything; a branch account sees only
 * its branch's orders, board and figures. The owner types the passwords here themselves.
 */
class AccountController extends Controller
{
    public function index()
    {
        return view('admin.accounts', [
            'accounts' => User::where('is_admin', true)->with('branch')->orderByRaw('branch_id IS NOT NULL')->orderBy('branch_id')->orderBy('id')->get(),
            'branches' => Branch::orderBy('sort')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:190|unique:users,email',
            'password' => ['required', Password::min(8)],
            'branch_id' => 'nullable|exists:branches,id',
            'perms' => 'array',
            'perms.*' => 'in:'.implode(',', User::PERMISSIONS),
        ]);
        User::create($this->withPerms($data, $request) + ['is_admin' => true]);
        return back()->with('ok', __('admin.acc.created'));
    }

    public function update(Request $request, User $user)
    {
        abort_unless($user->is_admin, 404);
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', Password::min(8)],
            'branch_id' => 'nullable|exists:branches,id',
            'perms' => 'array',
            'perms.*' => 'in:'.implode(',', User::PERMISSIONS),
        ]);
        // never leave the restaurant without an owner account
        if ($user->isOwner() && ! empty($data['branch_id']) && User::where('is_admin', true)->whereNull('branch_id')->count() < 2) {
            return back()->withErrors(['branch_id' => __('admin.acc.last_owner')]);
        }
        if (empty($data['password'])) unset($data['password']);
        $user->update($this->withPerms($data + ['branch_id' => $data['branch_id'] ?? null], $request));
        return back()->with('ok', __('site.admin.saved'));
    }

    public function destroy(Request $request, User $user)
    {
        abort_unless($user->is_admin, 404);
        if ($user->id === $request->user()->id) {
            return back()->withErrors(['user' => __('admin.acc.not_self')]);
        }
        if ($user->isOwner() && User::where('is_admin', true)->whereNull('branch_id')->count() < 2) {
            return back()->withErrors(['user' => __('admin.acc.last_owner')]);
        }
        $user->delete();
        return back()->with('ok', __('admin.acc.deleted'));
    }

    /** The ticked permissions (the form always sends the list, so none ticked = none). */
    private function withPerms(array $data, Request $request): array
    {
        unset($data['perms']);
        $data['permissions'] = $request->has('perms_sent')
            ? array_values(array_intersect(User::PERMISSIONS, (array) $request->input('perms', [])))
            : User::DEFAULT_PERMISSIONS;
        return $data;
    }
}
