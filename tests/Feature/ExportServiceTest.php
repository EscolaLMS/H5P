<?php

namespace EscolaLms\HeadlessH5P\Tests\Feature;

use EscolaLms\HeadlessH5P\Repositories\H5PFileStorageRepository;
use EscolaLms\HeadlessH5P\Repositories\H5PLibraryLanguageRepository;
use EscolaLms\HeadlessH5P\Repositories\H5PRepository;
use EscolaLms\HeadlessH5P\Services\H5PCoreService;
use EscolaLms\HeadlessH5P\Services\H5PExportService;
use EscolaLms\HeadlessH5P\Tests\TestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

class ExportServiceTest extends TestCase
{
    private const MEDIA_SIZE = 64 * 1024 * 1024;

    protected function setUp(): void
    {
        parent::setUp();

        config(['filesystems.default' => 's3']);
        Storage::fake('s3');
        File::deleteDirectory(storage_path('app/h5p/temp'));
    }

    public function testExportContainsMediaWithoutLoadingThemIntoMemory(): void
    {
        $this->createMedia('h5p/content/5/videos/video.mp4');
        Storage::put('h5p/content/5/images/image.png', 'image');

        $memory = memory_get_peak_usage();
        $this->assertTrue($this->export());
        $this->assertLessThan(self::MEDIA_SIZE / 2, memory_get_peak_usage() - $memory);

        $file = tempnam(sys_get_temp_dir(), 'h5p');
        File::put($file, Storage::get('h5p/exports/movie-5.h5p'));
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($file));
        $this->assertSame(self::MEDIA_SIZE, $zip->statName('content/videos/video.mp4')['size']);
        $this->assertSame('image', $zip->getFromName('content/images/image.png'));
        $this->assertSame('{"text":"new"}', $zip->getFromName('content/content.json'));
        $this->assertNotFalse($zip->locateName('h5p.json'));
        $this->assertSame(4, $zip->numFiles);
        $zip->close();
        File::delete($file);

        $this->assertSame([], File::allFiles(storage_path('app/h5p/temp')));
        $this->assertSame([], File::directories(storage_path('app/h5p/temp')));
        $this->assertSame([], Storage::allFiles('h5p/temp'));
    }

    private function export(): bool
    {
        $repository = new H5PRepository(new H5PLibraryLanguageRepository());
        $core = new H5PCoreService($repository, new H5PFileStorageRepository('/h5p'), '/h5p', 'en', true);

        return (new H5PExportService($repository, $core))->createExportFile([
            'id' => 5,
            'slug' => 'movie',
            'title' => 'Movie',
            'filtered' => '{"text":"new"}',
            'embedType' => 'div',
            'library' => ['name' => 'H5P.Movie'],
            'metadata' => [],
            'dependencies' => [],
        ]);
    }

    private function createMedia(string $path): void
    {
        $file = tmpfile();
        ftruncate($file, self::MEDIA_SIZE);
        Storage::put($path, $file);
    }
}
