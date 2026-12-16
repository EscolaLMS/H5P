<?php

namespace EscolaLms\HeadlessH5P\Tests\Repositories;

use EscolaLms\HeadlessH5P\Repositories\H5PFileStorageRepository;
use EscolaLms\HeadlessH5P\Tests\TestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class H5PFileStorageRepositoryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['filesystems.default' => 's3']);
        Storage::fake('s3');
    }

    public function testSaveContentCopiesFilesOfUnpackedPackageToDisk(): void
    {
        $package = storage_path('app/h5p/temp/h5p-test');
        File::ensureDirectoryExists("$package/content/images");
        File::put("$package/content/content.json", '{}');
        File::put("$package/content/images/image.png", 'image');

        (new H5PFileStorageRepository('/h5p'))->saveContent("$package/content", ['id' => 5]);

        File::deleteDirectory($package);
        Storage::assertExists('h5p/content/5/content.json');
        Storage::assertExists('h5p/content/5/images/image.png');
    }

    public function testExportContentCopiesFilesFromDisk(): void
    {
        Storage::put('h5p/content/5/content.json', '{}');
        Storage::put('h5p/content/5/images/image.png', 'image');

        (new H5PFileStorageRepository('/h5p'))->exportContent(5, '/h5p/temp/h5p-test/content');

        Storage::assertExists('h5p/temp/h5p-test/content/content.json');
        Storage::assertExists('h5p/temp/h5p-test/content/images/image.png');
    }
}
