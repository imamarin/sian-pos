<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProfitAllocationExpense extends Model
{
    use HasFactory;

    protected $fillable = [
        'branch_id',
        'allocation_key',
        'allocation_label',
        'expense_number',
        'expense_date',
        'amount',
        'payment_method',
        'description',
        'proof_path',
        'proof_name',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'expense_date' => 'datetime',
            'amount' => 'decimal:2',
        ];
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function isProofImage(): bool
    {
        if (!$this->proof_path) {
            return false;
        }

        $ext = strtolower(pathinfo($this->proof_path, PATHINFO_EXTENSION));

        return in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);
    }

    public function isProofPdf(): bool
    {
        if (!$this->proof_path) {
            return false;
        }

        return strtolower(pathinfo($this->proof_path, PATHINFO_EXTENSION)) === 'pdf';
    }
}
