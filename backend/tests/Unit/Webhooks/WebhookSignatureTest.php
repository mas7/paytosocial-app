<?php

use App\Modules\Webhooks\Support\WebhookSignature;

it('signs id.timestamp.body as Standard Webhooks v1 (published test vector)', function () {
    $signature = WebhookSignature::sign(
        'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw',
        'msg_p5jXN8AQM9LWM0D4loKWxJek',
        1614265330,
        '{"test": 2432232314}',
    );

    expect($signature)->toBe('v1,g0hM9SsE+OTPJTGt/tmIKtSyZlE3uFJELVlNIOLJ1OE=');
});

it('generates whsec_ secrets holding 32 random bytes', function () {
    $secret = WebhookSignature::generateSecret();

    expect($secret)->toStartWith('whsec_')
        ->and(strlen((string) base64_decode(substr($secret, 6), true)))->toBe(32)
        ->and(WebhookSignature::generateSecret())->not->toBe($secret);
});
