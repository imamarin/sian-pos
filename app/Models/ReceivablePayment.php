<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ReceivablePayment extends Model
{
    use HasFactory;

    protected $fillable = [
        'branch_id',
        'payment_number',
        'customer_id',
        'user_id',
        'cash_shift_id',
        'payment_date',
        'total_paid',
        'payment_method',
        'notes',
        'payment_proof',
        'payment_proof_name',
    ];

    protected function casts(): array
    {
        return [
            'payment_date' => 'datetime',
            'total_paid' => 'decimal:2',
        ];
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function cashShift()
    {
        return $this->belongsTo(CashShift::class);
    }

    public function allocations()
    {
        return $this->hasMany(ReceivablePaymentAllocation::class);
    }

    public function isPaymentProofImage(): bool
    {
        if (!$this->payment_proof) {
            return false;
        }

        $ext = strtolower(pathinfo($this->payment_proof, PATHINFO_EXTENSION));

        return in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);
    }

    public function isPaymentProofPdf(): bool
    {
        if (!$this->payment_proof) {
            return false;
        }

        return strtolower(pathinfo($this->payment_proof, PATHINFO_EXTENSION)) === 'pdf';
    }
}

