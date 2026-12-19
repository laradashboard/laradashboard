<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

test('module zip uses forward slashes and skips excluded folders', function () {
    $modulePath = base_path('modules/ZipFixtureModule');
    $output = storage_path('app/zip-fixture-module-test.zip');

    File::deleteDirectory($modulePath);
    File::ensureDirectoryExists("{$modulePath}/app/Models");
    File::ensureDirectoryExists("{$modulePath}/tests");
    File::put("{$modulePath}/module.json", json_encode(['name' => 'ZipFixtureModule', 'version' => '1.2.3']));
    File::put("{$modulePath}/app/Models/Thing.php", '<?php');
    File::put("{$modulePath}/tests/ThingTest.php", '<?php');

    try {
        $this->artisan('module:zip', [
            'module' => 'ZipFixtureModule',
            '--skip-composer' => true,
            '--skip-npm' => true,
            '--skip-compile' => true,
            '--output' => $output,
        ])->assertSuccessful();

        $zip = new ZipArchive();
        expect($zip->open($output))->toBeTrue();

        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $zip->close();

        expect($names)->toContain('ZipFixtureModule/app/Models/Thing.php')
            ->and(array_filter($names, fn (string $name) => str_contains($name, '\\')))->toBeEmpty()
            ->and(array_filter($names, fn (string $name) => str_contains($name, '/tests/')))->toBeEmpty();
    } finally {
        File::deleteDirectory($modulePath);
        File::delete($output);
    }
});
