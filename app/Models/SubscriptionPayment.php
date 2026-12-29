<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionPayment extends Model
{
    protected $fillable = [
        'enterprise_subscription_id', 'subscription_plan_id', 'amount', 'currency', 'method', 'billing_cycle',
        'status', 'reference', 'payer', 'submitted_by', 'confirmed_by', 'confirmed_at', 'purpose',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'confirmed_at' => 'datetime',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(EnterpriseSubscription::class, 'enterprise_subscription_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function methodLabel(): string
    {
        return $this->method === 'online' ? 'تحويل بنكي أونلاين' : 'دفع أوفلاين';
    }
}
