<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeePaymentAllocation extends Model
{
    protected $fillable = ['school_id', 'fee_payment_id', 'student_id', 'term_id', 'amount'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function payment(): BelongsTo { return $this->belongsTo(FeePayment::class, 'fee_payment_id'); }
    public function term(): BelongsTo { return $this->belongsTo(Term::class); }
}
