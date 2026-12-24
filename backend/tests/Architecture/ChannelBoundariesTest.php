<?php

/**
 * Publishing works with channels. Logins, per-channel credentials and tokens
 * belong to SocialAccounts, which resolves the token before a publish.
 */
test('the Publishing module never touches connections or tokens directly', function () {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/app/Modules/Publishing'));
    $violations = [];

    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $source = (string) file_get_contents($file->getPathname());

        foreach (['SocialConnection', 'ChannelOfficial', 'access_token', 'refresh_token'] as $forbidden) {
            if (str_contains($source, $forbidden)) {
                $violations[] = basename($file->getPathname()).": {$forbidden}";
            }
        }
    }

    expect($violations)->toBe([]);
});
