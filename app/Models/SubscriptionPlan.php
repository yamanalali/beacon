<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SubscriptionPlan extends Model
{
    protected $fillable = ['code', 'name_ar', 'monthly_price', 'currency', 'operation_limit', 'user_limit', 'active', 'sort_order'];

    protected function casts(): array
    {
        return [
            'monthly_price' => 'decimal:2',
            'operation_limit' => 'integer',
            'user_limit' => 'integer',
            'active' => 'boolean',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(EnterpriseSubscription::class);
    }

    /** Annual payment gives two months free: pay for 10 months and receive 12. */
    public function annualPrice(): string
    {
        return bcmul((string) $this->monthly_price, '10', 2);
    }
}
