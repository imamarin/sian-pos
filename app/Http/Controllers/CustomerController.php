<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\MemberLevel;
use App\Models\PointReward;
use App\Services\CustomerImportService;
use App\Services\ExcelExportService;
use App\Support\BranchContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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

    /**
     * Ekspor data pelanggan/member ke Excel (.xlsx) sesuai filter aktif.
     */
    public function exportExcel(Request $request, ExcelExportService $excelExport)
    {
        MemberLevel::ensureDefaultsSeeded();
        $levelsMap = MemberLevel::allOrdered()->keyBy('slug');

        $query = Customer::withCount('sales')->orderBy('name');

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('code', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $levelFilter = $request->input('member_level');
        if ($levelFilter) {
            $query->where('member_level', $levelFilter);
        }

        $customers = $query->get();
        $rows = [];
        $totalPoints = 0;
        $totalSalesCount = 0;

        foreach ($customers as $idx => $c) {
            $rawLvl = strtolower((string) $c->member_level);
            if ($rawLvl === 'silver') $rawLvl = 'reseller';
            if (in_array($rawLvl, ['gold', 'platinum'], true)) $rawLvl = 'dapur';
            $lvlName = $levelsMap->get($rawLvl)?->name ?? ucfirst($rawLvl ?: 'Regular');

            $totalPoints += (int) $c->points;
            $totalSalesCount += (int) $c->sales_count;

            $rows[] = [
                $idx + 1,
                $c->code,
                $c->name,
                $c->phone ?? '-',
                $c->email ?? '-',
                $c->address ?? '-',
                $lvlName,
                (int) $c->points,
                (int) $c->sales_count,
                $c->status ? 'Aktif' : 'Nonaktif',
                $c->created_at ? $c->created_at->format('d/m/Y') : '-',
            ];
        }

        $storeProfile = BranchContext::storeProfile();
        $subtitleParts = ['Total: ' . $customers->count() . ' pelanggan', 'Dicetak: ' . now()->format('d/m/Y H:i')];
        if ($levelFilter) {
            $subtitleParts[] = 'Level: ' . ($levelsMap->get($levelFilter)?->name ?? ucfirst($levelFilter));
        }
        if ($search) {
            $subtitleParts[] = "Cari: \"{$search}\"";
        }

        return $excelExport->download('Data-Pelanggan-' . now()->format('Ymd-His') . '.xlsx', [[
            'name' => 'Data Pelanggan',
            'title' => strtoupper($storeProfile['store_name']) . ' - DATA PELANGGAN & MEMBER',
            'subtitle' => implode(' | ', $subtitleParts),
            'headers' => ['No', 'Kode Pelanggan', 'Nama Pelanggan', 'No. WhatsApp / HP', 'Email', 'Alamat', 'Level Member', 'Poin Loyalitas', 'Total Transaksi', 'Status', 'Tanggal Daftar'],
            'column_types' => ['int', 'text', 'text', 'text', 'text', 'text', 'center', 'int', 'int', 'center', 'center'],
            'rows' => $rows,
            'totals' => ['', '', '', '', '', '', 'TOTAL', $totalPoints, $totalSalesCount, '', ''],
        ]]);
    }

    /**
     * Unduh template Excel (.xlsx) untuk import data pelanggan/member.
     */
    public function downloadImportTemplate(
        CustomerImportService $customerImportService,
        ExcelExportService $excelExport
    ) {
        return $excelExport->download(
            'template-import-pelanggan.xlsx',
            $customerImportService->buildTemplateSheets()
        );
    }

    /**
     * Proses import data pelanggan/member dari file Excel (.xlsx) atau CSV (.csv).
     */
    public function importExcel(Request $request, CustomerImportService $customerImportService)
    {
        $request->validate([
            'file' => ['required', 'file', 'max:5120', 'extensions:xlsx,csv,txt'],
            'duplicate_mode' => ['nullable', 'in:skip,update'],
            'update_points_on_existing' => ['nullable', 'boolean'],
        ], [
            'file.required' => 'Pilih file Excel (.xlsx) atau CSV (.csv) yang akan diimpor.',
            'file.max' => 'Ukuran file maksimal 5 MB.',
            'file.extensions' => 'Format file harus .xlsx atau .csv.',
        ]);

        $uploadedFile = $request->file('file');
        $extension = strtolower($uploadedFile->getClientOriginalExtension());

        try {
            $result = $customerImportService->import(
                filePath: $uploadedFile->getRealPath(),
                extension: $extension,
                options: [
                    'duplicate_mode' => $request->input('duplicate_mode', 'skip'),
                    'update_points_on_existing' => $request->boolean('update_points_on_existing', false),
                ],
                userId: Auth::id()
            );
        } catch (\Throwable $e) {
            return redirect()->route('customers.index')
                ->with('error', 'Import pelanggan gagal: ' . $e->getMessage());
        }

        $parts = [];
        if ($result['created'] > 0) $parts[] = "{$result['created']} pelanggan baru ditambahkan";
        if ($result['updated'] > 0) $parts[] = "{$result['updated']} diperbarui";
        if ($result['skipped'] > 0) $parts[] = "{$result['skipped']} dilewati";
        if ($result['failed'] > 0) $parts[] = "{$result['failed']} gagal";

        $message = 'Import pelanggan selesai: ' . (!empty($parts) ? implode(', ', $parts) : 'tidak ada data diproses') . '.';
        $flashKey = ($result['created'] > 0 || $result['updated'] > 0) ? 'success' : 'error';

        return redirect()->route('customers.index')
            ->with($flashKey, $message)
            ->with('import_result', $result);
    }
}
