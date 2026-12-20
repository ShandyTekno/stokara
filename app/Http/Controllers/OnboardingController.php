<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OnboardingController extends Controller
{
    public function complete(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user && $user->onboarding_completed_at === null) {
            $user->onboarding_completed_at = now();
            $user->save();
        }

        return back();
    }
}
