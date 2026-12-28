<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\MemberLevel;
use App\Models\PointReward;
use App\Support\BranchContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        MemberLevel::ensureDefaultsSeeded();
        $memberLevels = MemberLevel::allOrdered();

        $query = Customer::withCount('sales')->latest();

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('code', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($levelFilter = $request->input('member_level')) {
            $query->where('member_level', $levelFilter);
        }

        $customers = $query->paginate(10)->withQueryString();

        $rewardsQuery = PointReward::with(['product.unit'])
            ->where('is_active', true)
            ->orderBy('points_required')
            ->orderBy('name');
        BranchContext::applyScope($rewardsQuery, 'branch_id');
        $pointRewards = $rewardsQuery->get();

        return view('customers.index', compact('customers', 'memberLevels', 'pointRewards'));
    }

    public function store(Request $request)
    {
        MemberLevel::ensureDefaultsSeeded();

        $allowedSlugs = Schema::hasTable('member_levels')
            ? MemberLevel::pluck('slug')->toArray()
            : ['regular', 'reseller', 'dapur'];

        if (empty($allowedSlugs)) {
            $allowedSlugs = ['regular', 'reseller', 'dapur'];
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string'],
            'member_level' => ['nullable', 'string', Rule::in($allowedSlugs)],
        ]);

        $selectedLevel = $validated['member_level'] ?? 'regular';
        $validated['member_level'] = $selectedLevel;
        $validated['code'] = MemberLevel::generateNextCustomerCode($selectedLevel);
        $validated['points'] = 0;
        $validated['status'] = true;

        $customer = Customer::create($validated);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Pelanggan berhasil didaftarkan.',
                'data' => $customer,
            ]);
        }

        return redirect()->route('customers.index')->with('success', "Pelanggan baru berhasil ditambahkan dengan kode {$customer->code}.");
    }

    public function update(Request $request, Customer $customer)
    {
        MemberLevel::ensureDefaultsSeeded();

        $allowedSlugs = Schema::hasTable('member_levels')
            ? MemberLevel::pluck('slug')->toArray()
            : ['regular', 'reseller', 'dapur'];

        if (empty($allowedSlugs)) {
            $allowedSlugs = ['regular', 'reseller', 'dapur'];
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string'],
            'member_level' => ['required', 'string', Rule::in($allowedSlugs)],
            'status' => ['nullable', 'boolean'],
        ]);

        $newLevelSlug = $validated['member_level'];
        $levelModel = Schema::hasTable('member_levels')
            ? MemberLevel::where('slug', $newLevelSlug)->first()
            : null;
        $expectedPrefix = strtoupper(trim($levelModel?->code_prefix ?? ''));

        // Jika level member berubah atau prefix kode pelanggan belum sesuai kode level, buatkan kode baru sesuai levelnya
        if (
            $customer->member_level !== $newLevelSlug
            || ($expectedPrefix !== '' && !str_starts_with(strtoupper((string) $customer->code), $expectedPrefix . '-'))
        ) {
            $validated['code'] = MemberLevel::generateNextCustomerCode($newLevelSlug, $customer->id);
        }

        $validated['status'] = $request->boolean('status', true);
        $customer->update($validated);

        return redirect()->route('customers.index')->with('success', 'Data pelanggan berhasil diperbarui.');
    }

    public function destroy(Customer $customer)
    {
        if ($customer->sales()->count() > 0) {
            return back()->with('error', 'Pelanggan tidak dapat dihapus karena memiliki riwayat belanja.');
        }

        $customer->delete();
        return redirect()->route('customers.index')->with('success', 'Pelanggan berhasil dihapus.');
    }
}
