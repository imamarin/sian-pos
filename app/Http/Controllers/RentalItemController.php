<?php

namespace App\Http\Controllers;

use App\Models\RentalItem;
use App\Support\BranchContext;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RentalItemController extends Controller
{
    public function index(Request $request)
    {
        $query = RentalItem::latest();
        BranchContext::applyScope($query, 'branch_id');

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('code', 'like', "%{$search}%")
                  ->orWhere('category', 'like', "%{$search}%");
            });
        }

        $items = $query->paginate(15)->withQueryString();

        $allForStats = RentalItem::query();
        BranchContext::applyScope($allForStats, 'branch_id');
        $statsRows = $allForStats->get();
        $stats = [
            'total_sku' => $statsRows->count(),
            'total_qty' => (int) $statsRows->sum('total_qty'),
            'available_qty' => (int) $statsRows->sum('available_qty'),
            'rented_qty' => (int) $statsRows->sum('rented_qty'),
            'damaged_qty' => (int) $statsRows->sum('damaged_qty'),
        ];

        $nextId = (RentalItem::max('id') ?? 0) + 1;
        $suggestedCode = 'ALT-' . str_pad((string) $nextId, 3, '0', STR_PAD_LEFT);

        return view('rentals.items.index', compact('items', 'stats', 'suggestedCode'));
    }

    public function store(Request $request)
    {
        $branchId = BranchContext::operationalBranchId();
        $cleanMoney = fn ($v) => $v !== null && $v !== '' ? str_replace(['.', 'Rp', ' '], '', (string) $v) : '0';

        $request->merge([
            'daily_rate' => $cleanMoney($request->input('daily_rate')),
            'replacement_fee' => $cleanMoney($request->input('replacement_fee')),
        ]);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('rental_items', 'code')->where(fn ($q) => $q->where('branch_id', $branchId))],
            'name' => ['required', 'string', 'max:150'],
            'category' => ['nullable', 'string', 'max:100'],
            'total_qty' => ['required', 'integer', 'min:0'],
            'daily_rate' => ['required', 'numeric', 'min:0'],
            'replacement_fee' => ['nullable', 'numeric', 'min:0'],
            'description' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        RentalItem::create([
            'branch_id' => $branchId,
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'category' => $validated['category'] ?? null,
            'total_qty' => (int) $validated['total_qty'],
            'available_qty' => (int) $validated['total_qty'],
            'rented_qty' => 0,
            'damaged_qty' => 0,
            'daily_rate' => (float) $validated['daily_rate'],
            'replacement_fee' => (float) ($validated['replacement_fee'] ?? 0),
            'description' => $validated['description'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('rental-items.index')->with('success', "Alat grill '{$validated['name']}' berhasil ditambahkan.");
    }

    public function update(Request $request, RentalItem $rentalItem)
    {
        $branchId = $rentalItem->branch_id ?? BranchContext::operationalBranchId();
        $cleanMoney = fn ($v) => $v !== null && $v !== '' ? str_replace(['.', 'Rp', ' '], '', (string) $v) : '0';

        $request->merge([
            'daily_rate' => $cleanMoney($request->input('daily_rate')),
            'replacement_fee' => $cleanMoney($request->input('replacement_fee')),
        ]);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('rental_items', 'code')->where(fn ($q) => $q->where('branch_id', $branchId))->ignore($rentalItem->id)],
            'name' => ['required', 'string', 'max:150'],
            'category' => ['nullable', 'string', 'max:100'],
            'total_qty' => ['required', 'integer', 'min:0'],
            'damaged_qty' => ['nullable', 'integer', 'min:0'],
            'daily_rate' => ['required', 'numeric', 'min:0'],
            'replacement_fee' => ['nullable', 'numeric', 'min:0'],
            'description' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $rented = (int) $rentalItem->rented_qty;
        $damaged = max(0, (int) ($validated['damaged_qty'] ?? $rentalItem->damaged_qty));
        $total = max($rented + $damaged, (int) $validated['total_qty']);
        $available = max(0, $total - $rented - $damaged);

        $rentalItem->update([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'category' => $validated['category'] ?? null,
            'total_qty' => $total,
            'available_qty' => $available,
            'damaged_qty' => $damaged,
            'daily_rate' => (float) $validated['daily_rate'],
            'replacement_fee' => (float) ($validated['replacement_fee'] ?? 0),
            'description' => $validated['description'] ?? null,
            'is_active' => $request->boolean('is_active', false),
        ]);

        return redirect()->route('rental-items.index')->with('success', "Data alat '{$rentalItem->name}' berhasil diperbarui.");
    }

    public function destroy(RentalItem $rentalItem)
    {
        if ($rentalItem->rented_qty > 0) {
            return back()->with('error', "Alat '{$rentalItem->name}' sedang disewa ({$rentalItem->rented_qty} unit) dan tidak dapat dihapus.");
        }
        $rentalItem->delete();

        return redirect()->route('rental-items.index')->with('success', 'Alat grill berhasil dihapus.');
    }
}
