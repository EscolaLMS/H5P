<?php

namespace EscolaLms\HeadlessH5P\Services;

use EscolaLms\HeadlessH5P\Helpers\Helpers;
use EscolaLms\HeadlessH5P\Repositories\Contracts\H5PFrameworkInterface;
use EscolaLms\HeadlessH5P\Repositories\H5PFileStorageRepository;
use EscolaLms\HeadlessH5P\Services\Contracts\H5PFilesServiceContract;
use H5PCore;
use H5PFileStorage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\ExpectationFailedException;
use Symfony\Component\HttpFoundation\Response;

/**
 * H5P files and assets on S3, available by URL of the disk
 */
class S3FilesService implements H5PFilesServiceContract
{
    public function createFileStorage(): H5PFileStorage
    {
        return new H5PFileStorageRepository(Storage::path('/') . '/h5p');
    }

    public function createCore(H5PFrameworkInterface $repository, H5PFileStorage $fileStorage): H5PCore
    {
        return new H5PCoreService($repository, $fileStorage, Storage::url('h5p'), config('hh5p.language'), config('hh5p.h5p_export'));
    }

    public function getUrl(string $path): string
    {
        return Storage::url($path);
    }

    public function getConfigUrls(array $config): array
    {
        return [
            'url' => Storage::url($config['url']),
            'libraryUrl' => Storage::url($config['libraryUrl']),
            'get_laravelh5p_url' => Storage::url($config['get_laravelh5p_url']),
            'get_h5peditor_url' => Storage::url($config['get_h5peditor_url']) . '/',
            'get_h5pcore_url' => Storage::url($config['get_h5pcore_url']),
            'filesPath' => Storage::url('h5p/editor'), // TODO: diffrernt name
        ];
    }

    public function getAssetDirs(): array
    {
        return [
            env('AWS_URL') . '/h5p-editor',
            env('AWS_URL') . '/h5p-core',
        ];
    }

    public function saveEditorLanguage(string $languageScript, string $content): void
    {
        [$h5pEditorDir] = $this->getAssetDirs();

        Storage::put(Str::after($h5pEditorDir, env('AWS_URL')) . $languageScript, $content);
    }

    public function getAssetLinks(): array
    {
        return [
            Storage::path('h5p-core') => base_path() . '/vendor/h5p/h5p-core',
            Storage::path('h5p-editor') => base_path() . '/vendor/h5p/h5p-editor',
        ];
    }

    public function publishAsset(string $link, string $target, bool $relative = false, bool $overwrite = false): bool
    {
        if (!$overwrite && Storage::directoryExists($link)) {
            try {
                Storage::assertDirectoryEmpty($link);
            } catch (ExpectationFailedException $e) {
                return false;
            }
        }

        $this->copyToDisk($target, $link);

        return true;
    }

    public function moveFromLocalStorage(): bool
    {
        $source = storage_path('app/h5p');

        $this->copyToDisk($source, Storage::path('h5p'));
        Helpers::deleteFileTreeLocal($source);

        return true;
    }

    public function getFileHash(string $path): string
    {
        return hash('md5', Storage::get($this->getNameAfterPrefix($path)));
    }

    public function readFile(string $path): ?string
    {
        $name = $this->getNameAfterPrefix($path);

        if (Storage::exists($name)) {
            return Storage::get($name);
        }

        return file_exists($path) ? file_get_contents($path) : null;
    }

    public function saveFile(string $path, $stream): void
    {
        Storage::put($this->getNameAfterPrefix($path), $stream);
    }

    public function moveFile(string $from, string $to): void
    {
        $storagePath = Storage::path(config('hh5p.h5p_storage_path'));

        Storage::move($storagePath . $from, $storagePath . $to);
    }

    public function deleteContent(int $contentId): void
    {
        Helpers::deleteFileTree(config('hh5p.h5p_content_storage_path') . $contentId);
    }

    public function deleteLibrary(string $libraryDirectory): void
    {
        Helpers::deleteFileTree(storage_path('app/h5p/libraries/' . $libraryDirectory));
    }

    public function deleteTemporaryFiles(string $path): void
    {
        if (Storage::directoryExists($path)) {
            Helpers::deleteFileTree($path);
        } else {
            Storage::delete($path);
        }
    }

    public function getLibrarySemantics(string $libraryDirectory): ?string
    {
        $path = storage_path(config('hh5p.h5p_storage_path') . '/libraries/' . $libraryDirectory . '/semantics.json');

        return File::exists($path) ? File::get($path) : null;
    }

    public function getExportPath(string $filename): string
    {
        return 'h5p/exports/' . $filename;
    }

    public function downloadExport(string $path): Response
    {
        return Storage::download($path);
    }

    private function copyToDisk(string $source, string $destination): void
    {
        app(H5PFileStorageRepository::class, ['path' => env('AWS_URL')])->copyVendorFiles($source, $destination);
    }

    private function getNameAfterPrefix(string $path): string
    {
        return env('AWS_URL') ? Str::after($path, env('AWS_URL')) : $path;
    }
}
