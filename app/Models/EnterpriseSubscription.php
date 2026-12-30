<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EnterpriseSubscription extends Model
{
    protected $fillable = [
        'enterprise_id', 'subscription_plan_id', 'pending_plan_id', 'status', 'billing_cycle', 'payer',
        'starts_on', 'free_until', 'period_starts_on', 'period_ends_on', 'cancelled_at', 'access_until',
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'free_until' => 'date',
            'period_starts_on' => 'date',
            'period_ends_on' => 'date',
            'cancelled_at' => 'datetime',
            'access_until' => 'date',
        ];
    }

    public function enterprise(): BelongsTo
    {
        return $this->belongsTo(Enterprise::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function pendingPlan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'pending_plan_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }

    public function inFreeYear(): bool
    {
        return $this->status !== 'lifetime'
            && $this->free_until !== null
            && $this->free_until->gte(now()->startOfDay());
    }

    public function isLifetime(): bool
    {
        return $this->status === 'lifetime';
    }

    public function hasComplimentaryAccess(): bool
    {
        return $this->isLifetime() || $this->inFreeYear();
    }

    public function statusLabel(): string
    {
        if ($this->isLifetime()) {
            return 'مفعّل مدى الحياة';
        }

        if ($this->inFreeYear()) {
            return 'سنة مجانية بكامل الخدمات';
        }

        return match ($this->status) {
            'active' => 'اشتراك فعّال',
            'cancelled' => 'ملغى، والخدمة مستمرة حتى نهاية المدة',
            'expired' => 'منتهي',
            default => 'بانتظار اختيار الباقة والدفع',
        };
    }
}
