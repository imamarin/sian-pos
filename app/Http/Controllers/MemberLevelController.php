<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\MemberLevel;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class MemberLevelController extends Controller
{
    public function index()
    {
        MemberLevel::ensureDefaultsSeeded();

        $levels = MemberLevel::withCount('customers')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $badgeColors = MemberLevel::badgeColorOptions();

        return view('member-levels.index', compact('levels', 'badgeColors'));
    }

    public function store(Request $request)
    {
        MemberLevel::ensureDefaultsSeeded();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:member_levels,name'],
            'code_prefix' => ['required', 'string', 'max:15', 'alpha_num', 'unique:member_levels,code_prefix'],
            'badge_color' => ['nullable', 'string', 'max:30'],
            'description' => ['nullable', 'string', 'max:255'],
            'can_have_special_price' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'Nama level member wajib diisi.',
            'name.unique' => 'Nama level member ini sudah digunakan.',
            'code_prefix.required' => 'Kode prefix level wajib diisi (contoh: REG, RSL, DPR, AGN).',
            'code_prefix.unique' => 'Kode prefix level ini sudah digunakan oleh level lain.',
            'code_prefix.alpha_num' => 'Kode prefix hanya boleh berisi huruf dan angka tanpa spasi.',
        ]);

        $baseSlug = Str::slug($validated['name']);
        if ($baseSlug === '') {
            $baseSlug = strtolower($validated['code_prefix']);
        }
        $slug = $baseSlug;
        $counter = 1;
        while (MemberLevel::where('slug', $slug)->exists()) {
            $slug = $baseSlug . '-' . $counter++;
        }

        $maxOrder = (int) MemberLevel::max('sort_order');

        $level = MemberLevel::create([
            'name' => $validated['name'],
            'slug' => $slug,
            'code_prefix' => strtoupper(trim($validated['code_prefix'])),
            'badge_color' => $validated['badge_color'] ?? 'primary',
            'description' => $validated['description'] ?? null,
            'is_default' => false,
            'can_have_special_price' => $request->boolean('can_have_special_price', true),
            'sort_order' => $maxOrder + 1,
        ]);

        return redirect()->route('member-levels.index')
            ->with('success', "Level member '{$level->name}' (Kode: {$level->code_prefix}) berhasil ditambahkan.");
    }

    public function update(Request $request, MemberLevel $memberLevel)
    {
        MemberLevel::ensureDefaultsSeeded();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:member_levels,name,' . $memberLevel->id],
            'code_prefix' => ['required', 'string', 'max:15', 'alpha_num', 'unique:member_levels,code_prefix,' . $memberLevel->id],
            'badge_color' => ['nullable', 'string', 'max:30'],
            'description' => ['nullable', 'string', 'max:255'],
            'can_have_special_price' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'Nama level member wajib diisi.',
            'name.unique' => 'Nama level member ini sudah digunakan.',
            'code_prefix.required' => 'Kode prefix level wajib diisi.',
            'code_prefix.unique' => 'Kode prefix level ini sudah digunakan oleh level lain.',
        ]);

        $oldPrefix = strtoupper(trim($memberLevel->code_prefix));
        $newPrefix = strtoupper(trim($validated['code_prefix']));

        $memberLevel->update([
            'name' => $validated['name'],
            'code_prefix' => $newPrefix,
            'badge_color' => $validated['badge_color'] ?? $memberLevel->badge_color,
            'description' => $validated['description'] ?? null,
            'can_have_special_price' => $memberLevel->is_default
                ? false
                : $request->boolean('can_have_special_price', true),
        ]);

        // Jika kode prefix berubah, otomatis sesuaikan kode pelanggan pada level ini
        if ($oldPrefix !== $newPrefix) {
            $memberLevel->reindexCustomerCodes();
        }

        return redirect()->route('member-levels.index')
            ->with('success', "Data level member '{$memberLevel->name}' berhasil diperbarui.");
    }

    public function destroy(MemberLevel $memberLevel)
    {
        if ($memberLevel->is_default || $memberLevel->slug === 'regular') {
            return back()->with('error', 'Level Regular merupakan level dasar (default) pelanggan dan tidak dapat dihapus.');
        }

        $customersCount = Customer::where('member_level', $memberLevel->slug)->count();
        if ($customersCount > 0) {
            return back()->with('error', "Level '{$memberLevel->name}' tidak dapat dihapus karena masih digunakan oleh {$customersCount} pelanggan. Pindahkan level pelanggan tersebut terlebih dahulu.");
        }

        $name = $memberLevel->name;
        $memberLevel->delete();

        return redirect()->route('member-levels.index')
            ->with('success', "Level member '{$name}' berhasil dihapus.");
    }
}

