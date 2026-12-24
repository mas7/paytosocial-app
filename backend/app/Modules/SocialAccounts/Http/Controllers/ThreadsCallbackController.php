<?php

namespace App\Modules\SocialAccounts\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\SocialAccounts\Actions\DisconnectRemoteUser;
use App\Modules\SocialAccounts\Actions\EraseRemoteUserData;
use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use App\Modules\SocialAccounts\Http\Requests\MetaSignedRequestRequest;
use App\Modules\SocialAccounts\Integrations\Support\MetaSignedRequest;
use App\Modules\SocialAccounts\Models\SocialDataDeletion;
use Illuminate\Http\JsonResponse;

/**
 * The callbacks Meta calls for the Threads app: someone removed the app from their
 * Threads account (uninstall), or asked for their data to be deleted. Both are
 * authorised by the signed_request, signed with the Threads app secret.
 */
class ThreadsCallbackController extends Controller
{
    public function uninstall(MetaSignedRequestRequest $request, DisconnectRemoteUser $disconnect): JsonResponse
    {
        $disconnect->execute(ConnectionProvider::Threads, $this->userId($request));

        return response()->json(['success' => true]);
    }

    /** Meta shows the person the status URL and confirmation code. */
    public function dataDeletion(MetaSignedRequestRequest $request, EraseRemoteUserData $erase): JsonResponse
    {
        $receipt = $erase->execute(ConnectionProvider::Threads, $this->userId($request));

        return response()->json([
            'url' => route('api.v1.social-accounts.threads.data-deletion.status', $receipt->confirmation_code),
            'confirmation_code' => $receipt->confirmation_code,
        ]);
    }

    public function deletionStatus(string $code): JsonResponse
    {
        $receipt = SocialDataDeletion::query()
            ->where('provider', ConnectionProvider::Threads)
            ->where('confirmation_code', $code)
            ->firstOrFail();

        return response()->json([
            'confirmation_code' => $receipt->confirmation_code,
            'status' => 'completed',
            'completed_at' => $receipt->completed_at->toIso8601String(),
        ]);
    }

    private function userId(MetaSignedRequestRequest $request): string
    {
        return MetaSignedRequest::userId($request->signedRequest(), (string) config('services.social.threads.app_secret', ''));
    }
}
