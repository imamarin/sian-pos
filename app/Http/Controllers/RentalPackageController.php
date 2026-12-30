<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\RentalItem;
use App\Models\RentalPackage;
use App\Models\RentalPackageItem;
use App\Models\RentalPackageMaterial;
use App\Support\BranchContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RentalPackageController extends Controller
{
    public function index()
    {
        $query = RentalPackage::with(['materials.product.unit', 'items.item'])->latest();
        BranchContext::applyScope($query, 'branch_id');
        $packages = $query->get();

        return view('rentals.packages.index', compact('packages'));
    }

    public function create()
    {
        $productsQuery = Product::with('unit')->where('status', true)->orderBy('name');
        BranchContext::applyScope($productsQuery, 'branch_id');
        $products = $productsQuery->get();

        $itemsQuery = RentalItem::where('is_active', true)->orderBy('name');
        BranchContext::applyScope($itemsQuery, 'branch_id');
        $rentalItems = $itemsQuery->get();

        $nextId = (RentalPackage::max('id') ?? 0) + 1;
        $suggestedCode = 'PKT-' . str_pad((string) $nextId, 3, '0', STR_PAD_LEFT);

        return view('rentals.packages.form', [
            'package' => null,
            'products' => $products,
            'rentalItems' => $rentalItems,
            'suggestedCode' => $suggestedCode,
        ]);
    }

    public function store(Request $request)
    {
        $branchId = BranchContext::operationalBranchId();
        $cleanMoney = fn ($v) => $v !== null && $v !== '' ? str_replace(['.', 'Rp', ' '], '', (string) $v) : '0';

        $request->merge([
            'rental_fee' => $cleanMoney($request->input('rental_fee')),
            'service_fee' => $cleanMoney($request->input('service_fee')),
            'default_deposit' => $cleanMoney($request->input('default_deposit')),
        ]);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('rental_packages', 'code')->where(fn ($q) => $q->where('branch_id', $branchId))],
            'name' => ['required', 'string', 'max:150'],
            'rental_fee' => ['required', 'numeric', 'min:0'],
            'service_fee' => ['required', 'numeric', 'min:0'],
            'default_deposit' => ['nullable', 'numeric', 'min:0'],
            'description' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.rental_item_id' => ['required', 'exists:rental_items,id'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
            'materials' => ['nullable', 'array'],
            'materials.*.product_id' => ['nullable', 'exists:products,id'],
            'materials.*.qty' => ['nullable', 'numeric', 'min:0.001'],
            'materials.*.subtotal' => ['nullable', 'numeric', 'min:0'],
        ], [
            'items.required' => 'Paket wajib berisi minimal 1 alat grill.',
        ]);

        $this->savePackage(null, $validated, $branchId, $request->boolean('is_active', true));

        return redirect()->route('rental-packages.index')->with('success', "Paket sewa '{$validated['name']}' berhasil dibuat.");
    }

    public function edit(RentalPackage $rentalPackage)
    {
        $rentalPackage->load(['materials.product.unit', 'items.item']);

        $productsQuery = Product::with('unit')->where('status', true)->orderBy('name');
        BranchContext::applyScope($productsQuery, 'branch_id');
        $products = $productsQuery->get();

        $itemsQuery = RentalItem::where('is_active', true)->orderBy('name');
        BranchContext::applyScope($itemsQuery, 'branch_id');
        $rentalItems = $itemsQuery->get();

        return view('rentals.packages.form', [
            'package' => $rentalPackage,
            'products' => $products,
            'rentalItems' => $rentalItems,
            'suggestedCode' => $rentalPackage->code,
        ]);
    }

    public function update(Request $request, RentalPackage $rentalPackage)
    {
        $branchId = $rentalPackage->branch_id ?? BranchContext::operationalBranchId();
        $cleanMoney = fn ($v) => $v !== null && $v !== '' ? str_replace(['.', 'Rp', ' '], '', (string) $v) : '0';

        $request->merge([
            'rental_fee' => $cleanMoney($request->input('rental_fee')),
            'service_fee' => $cleanMoney($request->input('service_fee')),
            'default_deposit' => $cleanMoney($request->input('default_deposit')),
        ]);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('rental_packages', 'code')->where(fn ($q) => $q->where('branch_id', $branchId))->ignore($rentalPackage->id)],
            'name' => ['required', 'string', 'max:150'],
            'rental_fee' => ['required', 'numeric', 'min:0'],
            'service_fee' => ['required', 'numeric', 'min:0'],
            'default_deposit' => ['nullable', 'numeric', 'min:0'],
            'description' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.rental_item_id' => ['required', 'exists:rental_items,id'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
            'materials' => ['nullable', 'array'],
            'materials.*.product_id' => ['nullable', 'exists:products,id'],
            'materials.*.qty' => ['nullable', 'numeric', 'min:0.001'],
            'materials.*.subtotal' => ['nullable', 'numeric', 'min:0'],
        ]);

        $this->savePackage($rentalPackage, $validated, $branchId, $request->boolean('is_active', false));

        return redirect()->route('rental-packages.index')->with('success', "Paket sewa '{$validated['name']}' berhasil diperbarui.");
    }

    public function destroy(RentalPackage $rentalPackage)
    {
        $rentalPackage->delete();

        return redirect()->route('rental-packages.index')->with('success', 'Paket sewa berhasil dihapus.');
    }

    private function savePackage(?RentalPackage $existing, array $validated, ?int $branchId, bool $isActive): RentalPackage
    {
        return DB::transaction(function () use ($existing, $validated, $branchId, $isActive) {
            $materialRows = [];
            $materialTotal = 0.0;

            foreach ($validated['materials'] ?? [] as $m) {
                if (empty($m['product_id']) || (float) ($m['qty'] ?? 0) <= 0) {
                    continue;
                }
                $product = Product::findOrFail((int) $m['product_id']);
                $qty = (float) $m['qty'];
                $rawSub = isset($m['subtotal']) && $m['subtotal'] !== '' && $m['subtotal'] !== null
                    ? (float) $m['subtotal']
                    : round((float) $product->selling_price * $qty, 2);
                $unitPrice = $qty > 0 ? round($rawSub / $qty, 2) : (float) $product->selling_price;

                $materialTotal += $rawSub;
                $materialRows[] = [
                    'product_id' => $product->id,
                    'qty' => $qty,
                    'unit_price' => $unitPrice,
                    'subtotal' => round($rawSub, 2),
                ];
            }

            $rentalFee = round((float) $validated['rental_fee'], 2);
            $serviceFee = round((float) $validated['service_fee'], 2);
            $totalPrice = round($materialTotal + $rentalFee + $serviceFee, 2);

            $payload = [
                'branch_id' => $branchId,
                'code' => strtoupper(trim($validated['code'])),
                'name' => trim($validated['name']),
                'material_total' => round($materialTotal, 2),
                'rental_fee' => $rentalFee,
                'service_fee' => $serviceFee,
                'total_price' => $totalPrice,
                'default_deposit' => round((float) ($validated['default_deposit'] ?? 0), 2),
                'description' => $validated['description'] ?? null,
                'is_active' => $isActive,
            ];

            if ($existing) {
                $existing->update($payload);
                $package = $existing;
                $package->items()->delete();
                $package->materials()->delete();
            } else {
                $package = RentalPackage::create($payload);
            }

            foreach ($validated['items'] as $it) {
                RentalPackageItem::create([
                    'rental_package_id' => $package->id,
                    'rental_item_id' => (int) $it['rental_item_id'],
                    'qty' => (int) $it['qty'],
                ]);
            }

            foreach ($materialRows as $mr) {
                RentalPackageMaterial::create(array_merge(['rental_package_id' => $package->id], $mr));
            }

            return $package;
        });
    }
}
