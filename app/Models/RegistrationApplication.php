<?php

namespace App\Models;

use App\Ai\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Public self-registration request. Does not create an active login until Beacon reviews it.
 * TODO: BUSINESS DECISION REQUIRED — exact approval workflow and invitation linkage.
 */
class RegistrationApplication extends Model
{
    use HasPublicId;

    public const STATUSES = ['pending', 'approved', 'rejected', 'needs_completion'];

    protected $fillable = [
        'name',
        'email',
        'phone',
        'business_name',
        'city',
        'notes',
        'subscription_plan_id',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    protected $hidden = ['id', 'completion_token_hash'];

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
