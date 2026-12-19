<?php

declare(strict_types=1);

use App\Console\Commands\CoreZipCommand;
use Illuminate\Support\Facades\File;

test('core zip entries use forward slashes and skip excluded folders', function () {
    $source = storage_path('framework/testing/core-zip-fixture');
    $output = storage_path('framework/testing/core-zip-fixture.zip');

    File::deleteDirectory($source);
    File::ensureDirectoryExists("{$source}/app/Models");
    File::ensureDirectoryExists("{$source}/resources/js/node_modules/pkg");
    File::ensureDirectoryExists("{$source}/storage/logs");
    File::ensureDirectoryExists("{$source}/bootstrap/cache");
    File::ensureDirectoryExists("{$source}/modules/Crm");
    File::put("{$source}/app/Models/Thing.php", '<?php');
    File::put("{$source}/resources/js/node_modules/pkg/index.js", '');
    File::put("{$source}/storage/logs/laravel.log", 'secret');
    File::put("{$source}/bootstrap/cache/config.php", '<?php return [];');
    File::put("{$source}/modules/Crm/module.json", '{}');

    try {
        $zip = new ZipArchive();
        $zip->open($output, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $method = new ReflectionMethod(CoreZipCommand::class, 'addDirectoryToZip');
        $method->invoke(app(CoreZipCommand::class), $zip, $source, 'laradashboard');
        $zip->close();

        $zip->open($output);
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $zip->close();

        expect($names)->toContain('laradashboard/app/Models/Thing.php')
            ->and(array_filter($names, fn (string $name) => str_contains($name, '\\')))->toBeEmpty()
            ->and(array_filter($names, fn (string $name) => str_contains($name, 'node_modules')))->toBeEmpty()
            ->and(array_filter($names, fn (string $name) => str_contains($name, 'laravel.log')))->toBeEmpty()
            ->and(array_filter($names, fn (string $name) => str_contains($name, 'bootstrap/cache/')))->toBeEmpty()
            ->and(array_filter($names, fn (string $name) => str_contains($name, 'modules/Crm')))->toBeEmpty();
    } finally {
        File::deleteDirectory($source);
        File::delete($output);
    }
});
