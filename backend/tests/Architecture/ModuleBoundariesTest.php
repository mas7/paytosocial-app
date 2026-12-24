<?php

use Symfony\Component\Yaml\Yaml;

test('non-HTTP module code does not depend on module controllers', function () {
    $modulesPath = dirname(__DIR__, 2).'/app/Modules';
    $violations = [];

    if (is_dir($modulesPath)) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($modulesPath));

        foreach ($files as $file) {
            $path = $file->getPathname();

            if ($file->getExtension() !== 'php'
                || str_contains($path, '/Http/Controllers/')
                || str_contains($path, '/routes/')) {
                continue;
            }

            if (preg_match('/App\\\\Modules\\\\[^\\\\]+\\\\Http\\\\Controllers\\\\/', (string) file_get_contents($path))) {
                $violations[] = $path;
            }
        }
    }

    expect($violations)->toBe([]);
});

test('module HTTP controllers have the Controller suffix', function () {
    $controllers = glob(dirname(__DIR__, 2).'/app/Modules/*/Http/Controllers/*.php') ?: [];

    expect($controllers)->toBeArray();

    foreach ($controllers as $controller) {
        expect(pathinfo($controller, PATHINFO_FILENAME))->toEndWith('Controller');
    }
});

test('the API contract allows every rendered conflict error type', function () {
    $specification = Yaml::parseFile(dirname(__DIR__, 3).'/docs/api/openapi.yaml');

    expect($specification['components']['schemas']['Error']['properties']['error']['properties']['type']['enum'])
        ->toContain('conflict_error');
});
