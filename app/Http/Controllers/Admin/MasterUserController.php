<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\RsamApiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;

class MasterUserController extends Controller
{

    public function index(Request $request): Response
    {
        $admins = User::whereIn('role', ['admin', 'teknisi'])
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'email', 'unit', 'sub_unit', 'role', 'avatar_url', 'is_active', 'created_at']);

        $userQuery = User::where('role', 'user')
            ->withCount('tickets')
            ->orderBy('name', 'asc');

        if ($request->filled('search')) {
            $search = $request->search;
            $userQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('unit', 'like', "%{$search}%")
                  ->orWhere('sub_unit', 'like', "%{$search}%");
            });
        }

        $regularUsers = $userQuery->get(['id', 'name', 'email', 'unit', 'sub_unit', 'role', 'avatar_url', 'is_active', 'created_at']);

        return Inertia::render('Admin/Master/Users', [
            'admins' => $admins,
            'regularUsers' => $regularUsers,
            'filters' => $request->only(['search']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:6',
            'role' => 'nullable|in:admin,teknisi',
            'unit' => 'nullable|string|max:100',
            'sub_unit' => 'nullable|string|max:100',
        ]);

        $role = $request->input('role', 'admin');

        User::create([
            'name' => $request->name,
            'email' => strtolower(trim($request->email)),
            'password' => Hash::make($request->password),
            'role' => $role,
            'unit' => $request->unit ?: 'Manajemen Umum',
            'sub_unit' => $request->sub_unit ?: null,
            'is_active' => true,
        ]);

        Cache::forget('active_admins_list_v3');

        return redirect()->back()->with('success', 'Akun ' . ($role === 'teknisi' ? 'Teknisi' : 'Administrator') . ' baru berhasil ditambahkan.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        if (!in_array($user->role, ['admin', 'teknisi'], true)) {
            abort(403, 'Hanya akun administrator atau teknisi yang dapat dikelola secara lokal.');
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email,' . $user->id,
            'password' => 'nullable|string|min:6',
            'role' => 'nullable|in:admin,teknisi',
            'unit' => 'nullable|string|max:100',
            'sub_unit' => 'nullable|string|max:100',
            'is_active' => 'boolean',
        ]);

        $updateData = [
            'name' => $request->name,
            'email' => strtolower(trim($request->email)),
            'role' => $request->input('role', $user->role),
            'unit' => $request->unit,
            'sub_unit' => $request->sub_unit,
            'is_active' => $request->boolean('is_active', true),
        ];

        if ($request->filled('password')) {
            $updateData['password'] = Hash::make($request->password);
        }

        $user->update($updateData);
        Cache::forget('active_admins_list_v3');

        return redirect()->back()->with('success', 'Data petugas berhasil diperbarui.');
    }

    public function destroy(User $user): RedirectResponse
    {
        if (!in_array($user->role, ['admin', 'teknisi'], true)) {
            abort(403, 'Hanya akun administrator atau teknisi yang dapat dihapus dari sistem lokal.');
        }

        if ($user->id === Auth::id()) {
            return redirect()->back()->with('error', 'Anda tidak dapat menghapus akun yang sedang Anda gunakan.');
        }

        $user->delete();
        Cache::forget('active_admins_list_v3');
        return redirect()->back()->with('success', 'Akun petugas berhasil dihapus.');
    }

    public function syncFromRsam(): RedirectResponse
    {
        $remote = RsamApiService::fetchRemoteUsers(['limit' => 500]);

        if (!empty($remote['data']) && is_array($remote['data'])) {
            $count = 0;
            foreach ($remote['data'] as $rUser) {
                RsamApiService::syncOrCreateUser($rUser);
                $count++;
            }
            return redirect()->back()->with('success', "Berhasil menyinkronkan {$count} akun pegawai dari Helpdesk RSAM.");
        }

        return redirect()->back()->with('error', 'Gagal menyinkronkan data pengguna dari server Helpdesk RSAM.');
    }
}
