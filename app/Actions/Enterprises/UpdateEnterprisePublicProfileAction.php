<?php

namespace App\Actions\Enterprises;

use App\Actions\Audit\RecordAuditLog;
use App\Models\Enterprise;
use App\Models\User;

class UpdateEnterprisePublicProfileAction
{
    public function __construct(private RecordAuditLog $audit) {}

    /**
     * @param  array{enabled: bool, show_sector: bool, show_location: bool, show_registration: bool}  $data
     */
    public function execute(User $actor, Enterprise $enterprise, array $data): void
    {
        $before = [
            'enabled' => (bool) $enterprise->public_profile_enabled,
            'show_sector' => (bool) $enterprise->public_show_sector,
            'show_location' => (bool) $enterprise->public_show_location,
            'show_registration' => (bool) $enterprise->public_show_registration,
        ];

        $enterprise->forceFill([
            'public_profile_enabled' => $data['enabled'],
            'public_show_sector' => $data['show_sector'],
            'public_show_location' => $data['show_location'],
            'public_show_registration' => $data['show_registration'],
        ])->save();

        $this->audit->record($actor, 'enterprise.public_profile_updated', $enterprise, [
            'before' => $before,
            'after' => $data,
        ]);
    }
}
