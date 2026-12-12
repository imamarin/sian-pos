<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Support\ActivityLogger;
use App\Support\BranchContext;
use Illuminate\Http\Request;

class BranchController extends Controller
{
    public function index()
    {
        Branch::ensureDefaultBranch();

        $branches = Branch::withCount(['users', 'products', 'sales'])
            ->orderByDesc('is_headquarters')
            ->orderBy('id')
            ->get();

        $suggestedCode = Branch::generateNextCode();

        return view('branches.index', compact('branches', 'suggestedCode'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20', 'unique:branches,code'],
            'name' => ['required', 'string', 'max:150', 'unique:branches,name'],
            'address' => ['nullable', 'string'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:100'],
            'receipt_footer' => ['nullable', 'string'],
        ], [
            'code.required' => 'Kode cabang wajib diisi (contoh: CBG-02).',
            'code.unique' => 'Kode cabang ini sudah digunakan.',
            'name.required' => 'Nama cabang wajib diisi.',
            'name.unique' => 'Nama cabang ini sudah terdaftar.',
        ]);

        $branch = Branch::create([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'address' => $validated['address'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'receipt_footer' => $validated['receipt_footer'] ?? 'Terima kasih atas kunjungan Anda!',
            'is_headquarters' => false,
            'status' => true,
        ]);

        return redirect()->route('branches.index')
            ->with('success', "Cabang baru '{$branch->name}' ({$branch->code}) berhasil ditambahkan!");
    }

    public function update(Request $request, Branch $branch)
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20', 'unique:branches,code,' . $branch->id],
            'name' => ['required', 'string', 'max:150', 'unique:branches,name,' . $branch->id],
            'address' => ['nullable', 'string'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:100'],
            'receipt_footer' => ['nullable', 'string'],
            'status' => ['nullable', 'boolean'],
        ]);

        $branch->update([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'address' => $validated['address'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'receipt_footer' => $validated['receipt_footer'] ?? $branch->receipt_footer,
            'status' => $branch->is_headquarters ? true : $request->boolean('status', true),
        ]);

        return redirect()->route('branches.index')
            ->with('success', "Data cabang '{$branch->name}' berhasil diperbarui.");
    }

    public function destroy(Branch $branch)
    {
        if ($branch->is_headquarters) {
            return back()->with('error', 'Cabang Pusat tidak dapat dihapus.');
        }

        if ($branch->users()->count() > 0 || $branch->products()->count() > 0 || $branch->sales()->count() > 0) {
            $branch->update(['status' => false]);
            return back()->with('info', "Cabang '{$branch->name}' memiliki data terkait (pengguna/produk/transaksi), sehingga status diubah menjadi Nonaktif.");
        }

        if ((int) session(BranchContext::SESSION_KEY) === $branch->id) {
            session()->forget(BranchContext::SESSION_KEY);
        }

        $name = $branch->name;
        $branch->delete();

        return redirect()->route('branches.index')->with('success', "Cabang '{$name}' berhasil dihapus.");
    }

    /**
     * Ganti cabang aktif di sesi (khusus Super Admin / Owner / user dengan akses lintas cabang).
     */
    public function switchBranch(Request $request)
    {
        if (!BranchContext::canSwitchBranch()) {
            abort(403, 'Anda tidak memiliki akses berpindah cabang.');
        }

        $target = $request->input('branch_id');

        if ($target === 'all') {
            session([BranchContext::SESSION_KEY => 'all']);
            ActivityLogger::log(
                module: 'auth',
                action: 'switch_branch',
                description: 'Berpindah tampilan ke mode: Semua Cabang (Konsolidasi)'
            );
            return back()->with('success', 'Mode tampilan diubah ke: Semua Cabang (Konsolidasi).');
        }

        $branch = Branch::where('id', (int) $target)->where('status', true)->first();
        if (!$branch) {
            return back()->with('error', 'Cabang tujuan tidak ditemukan atau nonaktif.');
        }

        session([BranchContext::SESSION_KEY => $branch->id]);

        ActivityLogger::log(
            module: 'auth',
            action: 'switch_branch',
            description: "Berpindah cabang aktif ke: {$branch->name} ({$branch->code})",
            subject: $branch,
            branchId: $branch->id
        );

        return back()->with('success', "Cabang aktif berpindah ke: {$branch->name} ({$branch->code}).");
    }
}

