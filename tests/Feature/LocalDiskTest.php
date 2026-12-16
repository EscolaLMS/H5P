<?php

namespace EscolaLms\HeadlessH5P\Tests\Feature;

use Composer\Autoload\ClassLoader;
use EscolaLms\HeadlessH5P\Models\H5PLibrary;
use EscolaLms\HeadlessH5P\Models\H5PTempFile;
use EscolaLms\HeadlessH5P\Services\Contracts\H5PFilesServiceContract;
use EscolaLms\HeadlessH5P\Services\Contracts\HeadlessH5PServiceContract;
use EscolaLms\HeadlessH5P\Services\LocalFilesService;
use EscolaLms\HeadlessH5P\Services\S3FilesService;
use EscolaLms\HeadlessH5P\Tests\Stubs\StubH5PEditorFile;
use EscolaLms\HeadlessH5P\Tests\TestCase;
use EscolaLms\HeadlessH5P\Tests\Traits\H5PTestingTrait;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ReflectionClass;
use ZipArchive;

/**
 * Default disk other than s3 and no AWS_URL: H5P files are in storage/app/h5p, available by links
 * in the public directory, wherever the root of the disk is.
 */
class LocalDiskTest extends TestCase
{
    use DatabaseTransactions, H5PTestingTrait;

    private const PUBLIC_LINKS = ['h5p', 'h5p-core', 'h5p-editor'];

    private bool $vendorLinked = false;

    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('filesystems.default', 'local');
        $app['config']->set('filesystems.disks.local.root', $app->storagePath() . '/app/local-disk');
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->authenticateAsAdmin();
        $this->actingAs($this->user, 'api');

        // h5p:storage-link links assets from base_path('vendor'), the Testbench application has no vendor directory
        if (!file_exists(base_path('vendor'))) {
            $vendor = dirname((new ReflectionClass(ClassLoader::class))->getFileName(), 2);
            $this->vendorLinked = symlink($vendor, base_path('vendor'));
        }

        $this->artisan('h5p:storage-link')->run();
    }

    protected function tearDown(): void
    {
        foreach (self::PUBLIC_LINKS as $link) {
            if (is_link(public_path($link))) {
                unlink(public_path($link));
            }
        }

        if ($this->vendorLinked) {
            unlink(base_path('vendor'));
        }

        unset($_FILES['file']);
        File::deleteDirectory(storage_path('app/local-disk'));

        parent::tearDown();
    }

    public function testStorageLinkCreatesLinks(): void
    {
        $this->assertSame(storage_path('app/h5p'), readlink(public_path('h5p')));
        $this->assertFileExists(public_path('h5p-core/js/h5p.js'));
        $this->assertFileExists(public_path('h5p-editor/scripts/h5peditor.js'));
        $this->assertDiskIsEmpty();
    }

    /**
     * @dataProvider languageProvider
     */
    public function testSettingsPointToExistingFiles(string $lang): void
    {
        $id = $this->uploadHP5Content('image-juxtaposition.h5p')->getKey();

        $content = $this->getJson("/api/admin/hh5p/content/$id?lang=$lang")->assertOk();

        $this->assertPublicFiles($content->json('data.core.scripts'));
        $this->assertPublicFiles($content->json('data.core.styles'));
        $this->assertPublicFiles($content->json("data.contents.cid-$id.scripts") ?? $content->json('data.loadedJs'));
        $this->assertPublicFiles($content->json("data.contents.cid-$id.styles") ?? $content->json('data.loadedCss'));

        $editor = $this->getJson("/api/admin/hh5p/editor/$id?lang=$lang")->assertOk();

        $this->assertPublicFiles($editor->json('data.core.scripts'));
        $this->assertPublicFiles($editor->json('data.editor.assets.js'));
        $this->assertPublicFiles($editor->json('data.editor.assets.css'));
        $this->assertPublicFiles($editor->json("data.contents.cid-$id.scripts"));
        $this->assertPublicFiles($editor->json("data.contents.cid-$id.styles"));
        $this->assertDirectoryExists($this->publicFile($editor->json('data.editor.filesPath')));
        $this->assertDiskIsEmpty();
    }

    public function languageProvider(): array
    {
        return [['en'], ['pl']];
    }

    public function testEditorScriptsDependOnLanguage(): void
    {
        $en = $this->getJson('/api/admin/hh5p/editor?lang=en')->assertOk()->json('data.editor.assets.js.0');
        $pl = $this->getJson('/api/admin/hh5p/editor?lang=pl')->assertOk()->json('data.editor.assets.js.0');

        $this->assertNotSame($en, $pl);
        $this->assertStringContainsString(
            'Wybierz typ zasobu, którego chcesz użyć.',
            file_get_contents($this->publicFile($pl))
        );
    }

    public function testUploadedPackageIsSavedInStorage(): void
    {
        $id = $this->uploadHP5Content('image-juxtaposition.h5p')->getKey();

        $this->assertFileExists(storage_path("app/h5p/content/$id/images/imageAfter-58dd4cb3a5bc3.jpg"));
        $this->assertDiskIsEmpty();

        $this->delete("/api/admin/hh5p/content/$id")->assertOk();
        $this->assertDirectoryDoesNotExist(storage_path("app/h5p/content/$id"));
    }

    public function testExportContainsContentFiles(): void
    {
        $id = $this->uploadHP5Content('image-juxtaposition.h5p')->getKey();

        $response = $this->get("/api/admin/hh5p/content/$id/export")->assertOk()->assertDownload();

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
        $this->assertNotFalse($zip->locateName('h5p.json'));
        $this->assertNotFalse($zip->locateName('content/content.json'));
        $this->assertNotFalse($zip->locateName('content/images/imageAfter-58dd4cb3a5bc3.jpg'));
        $zip->close();
        $this->assertDiskIsEmpty();
    }

    public function testFileFromEditorIsMovedToContent(): void
    {
        $this->uploadHP5Content('arithmetic-quiz.h5p');

        $service = app(HeadlessH5PServiceContract::class);
        $file = new StubH5PEditorFile($service->getRepository());
        $file->type = 'image';
        $file->name = 'image.png';
        $_FILES['file'] = ['tmp_name' => __FILE__];

        $service->getFileStorage()->saveFile($file, 0);
        $this->assertFileExists(storage_path('app/h5p/editor/images/image.png'));

        H5PTempFile::create(['path' => '/editor/images/image.png', 'nonce' => 'nonce123']);
        $id = $this->postJson('/api/admin/hh5p/content', [
            'nonce' => 'nonce123',
            'library' => 'H5P.ArithmeticQuiz 1.1',
            'params' => '{"params":{"quizType":"arithmetic","arithmeticType":"addition","equationType":"intermediate","useFractions":false,"maxQuestions":20,"UI":{"score":"Score:"},"intro":"Artimethic quiz"},"metadata":{"license":"U","authors":[],"changes":[],"extraTitle":"Artimethic quiz","title":"Artimethic quiz"}}',
        ])->assertOk()->json('data.id');

        $this->assertFileExists(storage_path("app/h5p/content/$id/images/image.png"));
        $this->assertFileDoesNotExist(storage_path('app/h5p/editor/images/image.png'));
        $this->assertDiskIsEmpty();
    }

    public function testDeletedLibraryIsRemovedFromStorage(): void
    {
        $library = H5PLibrary::factory()->create(['name' => 'H5P.LocalDiskTest', 'major_version' => 1, 'minor_version' => 2]);
        $directory = storage_path('app/h5p/libraries/H5P.LocalDiskTest-1.2');
        File::ensureDirectoryExists($directory);

        $this->delete("/api/admin/hh5p/library/{$library->getKey()}")->assertOk();

        $this->assertDirectoryDoesNotExist($directory);
    }

    public function testStorageCopyKeepsFilesOnLocalDisk(): void
    {
        $id = $this->uploadHP5Content('image-juxtaposition.h5p')->getKey();

        $this->artisan('h5p:storage-copy')->run();

        $this->assertFileExists(storage_path("app/h5p/content/$id/images/imageAfter-58dd4cb3a5bc3.jpg"));
        $this->assertDiskIsEmpty();
    }

    public function testFilesServiceDependsOnDefaultDisk(): void
    {
        $this->assertInstanceOf(LocalFilesService::class, app(H5PFilesServiceContract::class));

        config(['filesystems.default' => 's3']);
        $service = app(H5PFilesServiceContract::class);
        config(['filesystems.default' => 'local']);

        $this->assertInstanceOf(S3FilesService::class, $service);
    }

    private function assertDiskIsEmpty(): void
    {
        $this->assertSame([], Storage::allFiles());
    }

    private function assertPublicFiles(?array $urls): void
    {
        $this->assertNotEmpty($urls);

        foreach ($urls as $url) {
            $this->assertFileExists($this->publicFile($url));
        }
    }

    private function publicFile(string $url): string
    {
        $this->assertStringStartsWith(url('h5p'), $url);

        return public_path(Str::before(Str::after($url, url('/') . '/'), '?'));
    }
}
