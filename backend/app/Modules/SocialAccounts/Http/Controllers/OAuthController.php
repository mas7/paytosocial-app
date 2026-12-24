<?php

namespace App\Modules\SocialAccounts\Http\Controllers;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Modules\SocialAccounts\Actions\BeginSocialOAuth;
use App\Modules\SocialAccounts\Actions\CompleteSocialOAuth;
use App\Modules\SocialAccounts\Data\ConnectResult;
use App\Modules\SocialAccounts\Http\OAuthBrowserCookie;
use App\Modules\SocialAccounts\Http\Requests\BeginSocialOAuthRequest;
use App\Modules\SocialAccounts\Http\Requests\CompleteSocialOAuthRequest;
use App\Modules\SocialAccounts\Http\Resources\ChannelResource;
use App\Modules\SocialAccounts\Http\Resources\ConnectionResource;
use App\Modules\SocialAccounts\Queries\OAuthReturnPath;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Throwable;

class OAuthController extends Controller
{
    public function begin(BeginSocialOAuthRequest $request, BeginSocialOAuth $begin): JsonResponse
    {
        $browserToken = OAuthBrowserCookie::tokenFor($request);

        return ApiResponse::json($request, [
            'success' => true,
            'data' => $begin->execute(
                $request->actor(),
                $request->workspace(),
                $request->platform(),
                $browserToken,
                $request->returnUrl(),
                $request->loginRoute(),
                $request->reconnectConnectionId(),
            ),
        ])->withCookie(OAuthBrowserCookie::make($browserToken));
    }

    /**
     * API clients get JSON: the login, any channel added, whether a pick
     * comes next, and for a Reconnect whether the same account signed in. A
     * browser, sent here by the provider, goes to the pick screen when
     * destinations must be chosen, otherwise back to the frontend path it
     * started from with `connected`, `reconnect=different_account` and the
     * original `login`, or an `error` code.
     */
    public function callback(
        CompleteSocialOAuthRequest $request,
        CompleteSocialOAuth $complete,
        OAuthReturnPath $returnPath,
    ): JsonResponse|RedirectResponse {
        if ($request->expectsJson()) {
            $result = $this->complete($request, $complete);

            return ApiResponse::json($request, [
                'success' => true,
                'data' => [
                    'connection' => (new ConnectionResource($result->connection))->resolve($request),
                    'channels' => ChannelResource::collection(collect($result->channels)->each->load('official.socialConnection'))->resolve($request),
                    'next' => $result->next,
                    'reconnect' => $result->reconnect,
                ],
            ]);
        }

        try {
            $result = $this->complete($request, $complete);
        } catch (DomainException $exception) {
            Log::warning('Social account connection failed.', [
                'platform' => $request->platform()->value,
                // Not `code`: the log redactor masks that key as an OAuth authorization code.
                'error_code' => $exception->errorCode,
            ]);

            return $this->backToFrontend($returnPath->execute($request->state()), ['error' => $exception->errorCode]);
        } catch (Throwable $exception) {
            report($exception);

            return $this->backToFrontend($returnPath->execute($request->state()), ['error' => 'OAUTH_FAILED']);
        }

        if ($result->needsPick()) {
            return $this->backToFrontend('/dashboard/accounts/add', ['connection' => $result->connection->id, 'platform' => $result->platform->value]);
        }

        if ($result->reachedDifferentAccount()) {
            return $this->backToFrontend($returnPath->execute($request->state()), [
                'reconnect' => ConnectResult::RECONNECT_DIFFERENT,
                'login' => (string) $result->reconnectedConnectionId,
                ...($result->channels === [] ? [] : ['connected' => $result->platform->value]),
            ]);
        }

        return $this->backToFrontend($returnPath->execute($request->state()), ['connected' => $result->platform->value]);
    }

    private function complete(CompleteSocialOAuthRequest $request, CompleteSocialOAuth $complete): ConnectResult
    {
        if ($request->providerError() !== null) {
            $complete->consume(
                $request->platform(),
                $request->state(),
                OAuthBrowserCookie::read($request),
                $request->expectedWorkspaceId(),
            );
            throw new DomainException(
                'The social platform declined authorization.',
                'authentication_error',
                'OAUTH_PROVIDER_DENIED',
                401,
            );
        }

        return $complete->execute(
            $request->platform(),
            $request->state(),
            OAuthBrowserCookie::read($request),
            (string) $request->code(),
            $request->expectedWorkspaceId(),
        );
    }

    /** @param  array<string, string>  $query */
    private function backToFrontend(string $path, array $query): RedirectResponse
    {
        $separator = str_contains($path, '?') ? '&' : '?';

        return redirect()->away(rtrim((string) config('paytosocial.frontend_url'), '/').$path.$separator.http_build_query($query));
    }
}
