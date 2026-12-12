<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\Role;
use App\Support\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class RoleController extends Controller
{
    public function index()
    {
        Permission::ensureCatalogSeeded();

        $roles = Role::with(['permissions'])->withCount('users')->orderBy('id')->get();
        $permissionsByGroup = Permission::orderBy('id')->get()->groupBy('group');
        $groupLabels = Permission::groupLabels();

        return view('roles.index', compact('roles', 'permissionsByGroup', 'groupLabels'));
    }

    public function store(Request $request)
    {
        Permission::ensureCatalogSeeded();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:roles,name'],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['integer', 'exists:permissions,id'],
        ], [
            'name.required' => 'Nama peran (role) wajib diisi.',
            'name.unique' => 'Nama peran (role) ini sudah terdaftar.',
        ]);

        $baseSlug = Str::slug($validated['name']);
        if ($baseSlug === '') {
            $baseSlug = 'role-' . time();
        }
        $slug = $baseSlug;
        $counter = 1;
        while (Role::where('slug', $slug)->exists()) {
            $slug = $baseSlug . '-' . $counter++;
        }

        $role = Role::create([
            'name' => $validated['name'],
            'slug' => $slug,
            'description' => $validated['description'] ?? null,
        ]);

        $role->permissions()->sync($validated['permissions'] ?? []);

        return redirect()->route('roles.index')->with('success', "Peran '{$role->name}' beserta hak aksesnya berhasil ditambahkan.");
    }

    public function update(Request $request, Role $role)
    {
        Permission::ensureCatalogSeeded();

        if ($role->slug === 'super-admin') {
            $validated = $request->validate([
                'name' => ['required', 'string', 'max:100', 'unique:roles,name,' . $role->id],
                'description' => ['nullable', 'string', 'max:255'],
            ]);

            $role->update([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? $role->description,
            ]);

            return redirect()->route('roles.index')->with('info', 'Role Super Admin selalu memiliki akses penuh ke seluruh fitur sistem.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:roles,name,' . $role->id],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['integer', 'exists:permissions,id'],
        ], [
            'name.required' => 'Nama peran (role) wajib diisi.',
            'name.unique' => 'Nama peran (role) ini sudah digunakan.',
        ]);

        $oldPerms = $role->permissions()->pluck('slug')->sort()->values()->all();

        $role->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
        ]);

        $role->permissions()->sync($validated['permissions'] ?? []);
        $newPerms = $role->permissions()->pluck('slug')->sort()->values()->all();

        if ($oldPerms !== $newPerms) {
            ActivityLogger::log(
                module: 'user',
                action: 'updated',
                description: "Memperbarui hak akses (permission) peran '{$role->name}' (" . count($newPerms) . ' izin aktif)',
                subject: $role,
                oldValues: ['permissions' => implode(', ', $oldPerms)],
                newValues: ['permissions' => implode(', ', $newPerms)]
            );
        }

        return redirect()->route('roles.index')->with('success', "Peran '{$role->name}' dan pengaturan hak aksesnya berhasil diperbarui.");
    }

    public function destroy(Role $role)
    {
        if ($role->slug === 'super-admin') {
            return back()->with('error', 'Peran Super Admin merupakan peran utama sistem dan tidak dapat dihapus.');
        }

        $usersCount = $role->users()->count();
        if ($usersCount > 0) {
            return back()->with('error', "Peran '{$role->name}' tidak dapat dihapus karena masih digunakan oleh {$usersCount} pengguna. Ubah peran pengguna tersebut terlebih dahulu.");
        }

        $roleName = $role->name;
        $role->permissions()->detach();
        $role->delete();

        return redirect()->route('roles.index')->with('success', "Peran '{$roleName}' berhasil dihapus.");
    }
}

