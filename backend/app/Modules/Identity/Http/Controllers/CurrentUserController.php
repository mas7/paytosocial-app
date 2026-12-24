<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Actions\DeleteAccount;
use App\Modules\Identity\Http\Resources\CurrentUserResource;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Queries\AccountExport;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class CurrentUserController extends Controller
{
    public function show(Request $request): CurrentUserResource
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        return new CurrentUserResource($user);
    }

    /** The account's data as a JSON download (no tokens, secrets or passwords). */
    public function export(Request $request, AccountExport $export): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return response()->json($export->execute($user), 200, [
            'Content-Disposition' => 'attachment; filename="paytosocial-export-'.now()->toDateString().'.json"',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function destroy(Request $request, DeleteAccount $deleteAccount): Response
    {
        $request->validate([
            'password' => ['required', 'string', 'current_password:web'],
        ], [
            'password.current_password' => __('The provided password does not match your current password.'),
        ]);

        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $deleteAccount->execute($user);
        $guard = Auth::guard('web');
        abort_unless($guard instanceof SessionGuard, 500);
        $guard->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
