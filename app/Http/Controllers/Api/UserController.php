<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    private function adminOnly(Request $request): void
    {
        abort_unless(
            $request->user()->hasRole('admin'),
            403,
            'Only Admin can manage users.'
        );
    }

    private function format(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'designation' => $user->designation,
            'industry' => $user->industry,
            'status' => $user->status,
            'role' => strtolower($user->getRoleNames()->first() ?? 'sales'),
        ];
    }

    public function index(Request $request)
    {
        $this->adminOnly($request);

        return response()->json([
            'data' => User::with('roles')->latest()->get()
                ->map(fn ($user) => $this->format($user)),
        ]);
    }

    public function store(Request $request)
    {
        $this->adminOnly($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'phone' => ['nullable', 'string', 'max:30'],
            'designation' => ['nullable', 'string', 'max:255'],
            'industry' => ['required', Rule::in(['all', 'it', 'auto', 'mfg'])],
            'status' => ['required', Rule::in(['Active', 'Disabled'])],
            'role' => ['required', Rule::in(['admin', 'sales', 'ops'])],
        ]);

        $user = User::create([
            ...collect($validated)->except(['role', 'password'])->all(),
            'password' => Hash::make($validated['password']),
        ]);

        $user->assignRole($validated['role']);

        return response()->json([
            'data' => $this->format($user),
        ], 201);
    }

    public function update(Request $request, User $user)
    {
        $this->adminOnly($request);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => [
                'sometimes',
                'required',
                'email',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'password' => ['sometimes', 'nullable', 'string', 'min:8'],
            'phone' => ['nullable', 'string', 'max:30'],
            'designation' => ['nullable', 'string', 'max:255'],
            'industry' => ['sometimes', Rule::in(['all', 'it', 'auto', 'mfg'])],
            'status' => ['required', Rule::in(['Active', 'Disabled'])],
            'role' => ['sometimes', Rule::in(['admin', 'sales', 'ops'])],
        ]);

        $role = $validated['role'] ?? null;
        unset($validated['role']);

        if (!empty($validated['password'])) {
            $validated['password'] = Hash::make($validated['password']);
        } else {
            unset($validated['password']);
        }

        $user->update($validated);

        if ($role) {
            $user->syncRoles([$role]);
        }

        return response()->json([
            'data' => $this->format($user->fresh()),
        ]);
    }

    public function destroy(Request $request, User $user)
    {
        $this->adminOnly($request);

        abort_if($request->user()->id === $user->id, 422, 'You cannot delete your own account.');

        $user->delete();

        return response()->json([
            'message' => 'User deleted successfully',
        ]);
    }
}
