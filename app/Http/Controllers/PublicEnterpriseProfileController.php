<?php

namespace App\Http\Controllers;

use App\Enums\EnterpriseRegistrationStatus;
use App\Models\Enterprise;
use App\Support\UiTranslations;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class PublicEnterpriseProfileController extends Controller
{
    public function show(Enterprise $enterprise): Response
    {
        if ($enterprise->isArchived() || ! $enterprise->public_profile_enabled) {
            throw new NotFoundHttpException;
        }

        $location = $enterprise->public_show_location ? $enterprise->location : null;
        $locationLabel = null;
        if (is_string($location) && $location !== '') {
            $translated = UiTranslations::get('smes.location.'.$location);
            $locationLabel = $translated !== 'smes.location.'.$location ? $translated : $location;
        }

        $registrationLabel = null;
        if ($enterprise->public_show_registration) {
            $registrationLabel = EnterpriseRegistrationStatus::tryFromMixed($enterprise->registration_status)?->label()
                ?? $enterprise->registration_status;
        }

        view()->share([
            'shareTitle' => $enterprise->business_name,
            'shareDescription' => UiTranslations::get('public_profile.kicker'),
        ]);

        return Inertia::render('PublicProfile/Show', [
            'profile' => [
                'business_name' => $enterprise->business_name,
                'sector' => $enterprise->public_show_sector ? $enterprise->sector : null,
                'location_label' => $locationLabel,
                'registration_status_label' => $registrationLabel,
            ],
        ]);
    }
}
