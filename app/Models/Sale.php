<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sale extends Model
{
    use HasFactory, BelongsToStore;

    public const string STATUS_COMPLETED = 'completed';

    public const string STATUS_VOID_REQUESTED = 'void_requested';

    public const string STATUS_VOIDED = 'voided';

    protected $fillable = [
        'user_id', 'invoice_number', 'sold_at',
        'total_amount', 'discount_amount', 'amount_paid', 'change_amount',
        'payment_method', 'notes',
        'status', 'void_reason', 'void_requested_by', 'void_approved_by', 'voided_at',
    ];

    protected function casts(): array
    {
        return [
            'sold_at' => 'datetime',
            'voided_at' => 'datetime',
            'total_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'change_amount' => 'decimal:2',
            'payment_method' => PaymentMethod::class,
        ];
    }

    public function scopeNotVoided(Builder $query): Builder
    {
        return $query->where('sales.status', '!=', self::STATUS_VOIDED);
    }

    public function isVoided(): bool
    {
        return $this->status === self::STATUS_VOIDED;
    }

    public function isVoidRequested(): bool
    {
        return $this->status === self::STATUS_VOID_REQUESTED;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function voidRequester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'void_requested_by');
    }

    public function voidApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'void_approved_by');
    }

    public function details(): HasMany
    {
        return $this->hasMany(SaleDetail::class);
    }
}
