<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Laravel\Fortify\Contracts\VerifyEmailResponse;

/** The verification link is opened in a browser on the API host; return the user to the frontend dashboard. */
class FrontendEmailVerifiedResponse implements VerifyEmailResponse
{
    public function toResponse($request): JsonResponse|RedirectResponse
    {
        if ($request->wantsJson()) {
            return new JsonResponse('', 204);
        }

        return redirect()->away(rtrim((string) config('paytosocial.frontend_url'), '/').'/dashboard?verified=1');
    }
}
