<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateMachine
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = config('paytosocial.machine_secret');
        $timestamp = $request->header('X-Machine-Timestamp');
        $nonce = $request->header('X-Machine-Nonce');
        $signature = $request->header('X-Machine-Signature');

        if ($request->user() !== null
            || $request->header('Authorization') !== null
            || ! is_string($secret) || $secret === ''
            || ! is_string($timestamp) || preg_match('/^\d{10}$/D', $timestamp) !== 1
            || abs(now()->timestamp - (int) $timestamp) > 300
            || ! is_string($nonce) || preg_match('/^[a-f0-9]{64}$/D', $nonce) !== 1
            || ! is_string($signature) || preg_match('/^[A-Fa-f0-9]{64}$/D', $signature) !== 1) {
            throw new AuthenticationException;
        }

        $payload = $timestamp."\n".$nonce."\n".$request->getMethod()."\n".$request->getRequestUri()."\n".$request->getContent();
        $expected = hash_hmac('sha256', $payload, $secret);
        if (! hash_equals($expected, strtolower($signature))) {
            throw new AuthenticationException;
        }

        if (! Cache::add('machine-nonce:'.hash('sha256', $nonce), true, now()->addMinutes(6))) {
            throw new AuthenticationException;
        }

        $request->attributes->set('principal_type', 'machine');

        return $next($request);
    }
}
