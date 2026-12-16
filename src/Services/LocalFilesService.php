<?php

namespace EscolaLms\HeadlessH5P\Services;

use EscolaLms\HeadlessH5P\Helpers\Helpers;
use EscolaLms\HeadlessH5P\Repositories\Contracts\H5PFrameworkInterface;
use EscolaLms\HeadlessH5P\Repositories\H5PLocalFileStorageRepository;
use EscolaLms\HeadlessH5P\Services\Contracts\H5PFilesServiceContract;
use H5PCore;
use H5PFileStorage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * H5P files in storage/app/h5p, available by links in the public directory
 */
class LocalFilesService implements H5PFilesServiceContract
{
    public function createFileStorage(): H5PFileStorage
    {
        return new H5PLocalFileStorageRepository($this->getPath());
    }

    public function createCore(H5PFrameworkInterface $repository, H5PFileStorage $fileStorage): H5PCore
    {
        return new H5PCore($repository, $fileStorage, url('h5p'), config('hh5p.language'), config('hh5p.h5p_export'));
    }

    public function getUrl(string $path): string
    {
        return url($path);
    }

    public function getConfigUrls(array $config): array
    {
        return [
            'url' => asset($config['url']),
            'libraryUrl' => url($config['libraryUrl']) . '/',
            'get_laravelh5p_url' => url($config['get_laravelh5p_url']),
            'get_h5peditor_url' => url($config['get_h5peditor_url']) . '/',
            'get_h5pcore_url' => url($config['get_h5pcore_url']),
            'filesPath' => url('h5p/editor'), // TODO: diffrernt name
        ];
    }

    public function getAssetDirs(): array
    {
        $h5pEditorDir = file_exists(__DIR__ . '/../../vendor/h5p/h5p-editor')
            ? __DIR__ . '/../../vendor/h5p/h5p-editor'
            : __DIR__ . '/../../../../../vendor/h5p/h5p-editor';
        $h5pCoreDir = file_exists(__DIR__ . '/../../vendor/h5p/h5p-core')
            ? __DIR__ . '/../../vendor/h5p/h5p-core'
            : __DIR__ . '/../../../../../vendor/h5p/h5p-core';

        return [$h5pEditorDir, $h5pCoreDir];
    }

    public function saveEditorLanguage(string $languageScript, string $content): void
    {
        [$h5pEditorDir] = $this->getAssetDirs();

        File::replace($h5pEditorDir . $languageScript, $content);
    }

    public function getAssetLinks(): array
    {
        return [
            public_path('h5p') => $this->getPath(),
            public_path('h5p-core') => base_path() . '/vendor/h5p/h5p-core',
            public_path('h5p-editor') => base_path() . '/vendor/h5p/h5p-editor',
        ];
    }

    public function publishAsset(string $link, string $target, bool $relative = false, bool $overwrite = false): bool
    {
        if (file_exists($link)) {
            return false;
        }

        if (is_link($link)) {
            File::delete($link);
        }

        $relative ? File::relativeLink($target, $link) : File::link($target, $link);

        return true;
    }

    public function moveFromLocalStorage(): bool
    {
        return false;
    }

    public function getFileHash(string $path): string
    {
        return hash_file('md5', $path);
    }

    public function readFile(string $path): ?string
    {
        return file_exists($path) ? file_get_contents($path) : null;
    }

    public function saveFile(string $path, $stream): void
    {
        file_put_contents($path, $stream);
    }

    public function moveFile(string $from, string $to): void
    {
        File::ensureDirectoryExists(dirname($this->getPath($to)));
        File::move($this->getPath($from), $this->getPath($to));
    }

    public function deleteContent(int $contentId): void
    {
        Helpers::deleteFileTreeLocal($this->getPath('/content/' . $contentId));
    }

    public function deleteLibrary(string $libraryDirectory): void
    {
        Helpers::deleteFileTreeLocal($this->getPath('/libraries/' . $libraryDirectory));
    }

    public function deleteTemporaryFiles(string $path): void
    {
        // Accepts also a path relative to the default disk
        $path = file_exists($path) ? $path : Storage::path($path);

        is_dir($path) ? Helpers::deleteFileTreeLocal($path) : File::delete($path);
    }

    public function getLibrarySemantics(string $libraryDirectory): ?string
    {
        $path = $this->getPath('/libraries/' . $libraryDirectory . '/semantics.json');

        return File::exists($path) ? File::get($path) : null;
    }

    public function getExportPath(string $filename): string
    {
        return $this->getPath('/exports/' . $filename);
    }

    public function downloadExport(string $path): Response
    {
        return response()->download($path, '', [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, post-check=0, pre-check=0',
        ]);
    }

    private function getPath(string $path = ''): string
    {
        return storage_path('app/h5p' . $path);
    }
}
