<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Product;
use App\Models\StockTransfer;
use App\Models\StockTransferDetail;
use App\Support\ActivityLogger;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;

class StockTransferService
{
    public function __construct(
        protected StockService $stockService
    ) {}

    public function generateTransferNumber(): string
    {
        $date = Carbon::now()->format('Ymd');
        $count = StockTransfer::whereDate('created_at', Carbon::today())->count() + 1;
        $number = 'TRF-' . $date . '-' . str_pad((string) $count, 4, '0', STR_PAD_LEFT);

        while (StockTransfer::where('transfer_number', $number)->exists()) {
            $count++;
            $number = 'TRF-' . $date . '-' . str_pad((string) $count, 4, '0', STR_PAD_LEFT);
        }

        return $number;
    }

    /**
     * Proses transfer stok antar cabang secara atomik.
     *
     * @throws Exception
     */
    public function createTransfer(array $data, int $userId): StockTransfer
    {
        return DB::transaction(function () use ($data, $userId) {
            $fromBranchId = (int) $data['from_branch_id'];
            $toBranchId = (int) $data['to_branch_id'];

            if ($fromBranchId === $toBranchId) {
                throw new Exception('Cabang asal dan cabang tujuan tidak boleh sama.');
            }

            $fromBranch = Branch::findOrFail($fromBranchId);
            $toBranch = Branch::findOrFail($toBranchId);

            $itemsInput = $data['items'] ?? [];
            $validItems = [];

            foreach ($itemsInput as $item) {
                $qty = (float) ($item['qty'] ?? 0);
                if ($qty <= 0 || empty($item['product_id'])) {
                    continue;
                }

                $sourceProduct = Product::where('id', (int) $item['product_id'])
                    ->where('branch_id', $fromBranchId)
                    ->lockForUpdate()
                    ->first();

                if (!$sourceProduct) {
                    throw new Exception("Produk ID {$item['product_id']} tidak ditemukan pada cabang asal ({$fromBranch->name}).");
                }

                if ((float) $sourceProduct->stock < $qty) {
                    throw new Exception("Stok '{$sourceProduct->name}' di {$fromBranch->name} tidak mencukupi (tersedia: {$sourceProduct->stock}, diminta: {$qty}).");
                }

                $validItems[] = [
                    'source_product' => $sourceProduct,
                    'qty' => $qty,
                    'notes' => $item['notes'] ?? null,
                ];
            }

            if (empty($validItems)) {
                throw new Exception('Pilih minimal 1 produk dengan kuantitas transfer lebih dari 0.');
            }

            $transferNumber = $this->generateTransferNumber();
            $transferDate = !empty($data['transfer_date']) ? Carbon::parse($data['transfer_date']) : Carbon::now();

            $transfer = StockTransfer::create([
                'transfer_number' => $transferNumber,
                'from_branch_id' => $fromBranchId,
                'to_branch_id' => $toBranchId,
                'user_id' => $userId,
                'transfer_date' => $transferDate,
                'status' => 'completed',
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($validItems as $vItem) {
                /** @var Product $sourceProduct */
                $sourceProduct = $vItem['source_product'];
                $qty = $vItem['qty'];

                // 1. Kurangi stok di cabang asal
                $this->stockService->recordMovement(
                    product: $sourceProduct,
                    type: 'adjustment',
                    qtyIn: 0,
                    qtyOut: $qty,
                    userId: $userId,
                    refType: StockTransfer::class,
                    refId: $transfer->id,
                    notes: "Transfer Keluar #{$transferNumber} ke {$toBranch->name}"
                );

                // 2. Cari atau kloning otomatis produk di cabang tujuan
                $targetProduct = BranchProductResolver::findOrCloneForBranch($sourceProduct, $toBranchId);

                // 3. Tambah stok di cabang tujuan
                $this->stockService->recordMovement(
                    product: $targetProduct,
                    type: 'adjustment',
                    qtyIn: $qty,
                    qtyOut: 0,
                    userId: $userId,
                    refType: StockTransfer::class,
                    refId: $transfer->id,
                    notes: "Transfer Masuk #{$transferNumber} dari {$fromBranch->name}"
                );

                StockTransferDetail::create([
                    'stock_transfer_id' => $transfer->id,
                    'source_product_id' => $sourceProduct->id,
                    'target_product_id' => $targetProduct->id,
                    'qty' => $qty,
                    'cost_price' => $sourceProduct->cost_price,
                    'notes' => $vItem['notes'],
                ]);
            }

            ActivityLogger::log(
                module: 'transfer',
                action: 'transferred',
                description: "Transfer stok #{$transferNumber} dari {$fromBranch->name} ke {$toBranch->name} (" . count($validItems) . ' produk)',
                subject: $transfer,
                newValues: [
                    'transfer_number' => $transferNumber,
                    'from_branch' => $fromBranch->name,
                    'to_branch' => $toBranch->name,
                    'items_count' => count($validItems),
                ],
                branchId: $fromBranchId
            );

            return $transfer->load(['fromBranch', 'toBranch', 'user', 'details.sourceProduct.unit', 'details.targetProduct.unit']);
        });
    }
}

