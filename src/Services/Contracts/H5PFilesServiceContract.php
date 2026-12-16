<?php

namespace EscolaLms\HeadlessH5P\Services\Contracts;

use EscolaLms\HeadlessH5P\Repositories\Contracts\H5PFrameworkInterface;
use H5PCore;
use H5PFileStorage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Everything that depends on where H5P files are stored
 */
interface H5PFilesServiceContract
{
    public function createFileStorage(): H5PFileStorage;

    public function createCore(H5PFrameworkInterface $repository, H5PFileStorage $fileStorage): H5PCore;

    public function getUrl(string $path): string;

    /** Replaces paths in the hh5p config with URLs */
    public function getConfigUrls(array $config): array;

    /** Directories of h5p-editor and h5p-core, in this order */
    public function getAssetDirs(): array;

    public function saveEditorLanguage(string $languageScript, string $content): void;

    /** Assets to publish, public location => source */
    public function getAssetLinks(): array;

    /** Returns false when the asset is already published */
    public function publishAsset(string $link, string $target, bool $relative = false, bool $overwrite = false): bool;

    /** Moves files from storage/app/h5p to the disk, returns false when they should stay there */
    public function moveFromLocalStorage(): bool;

    public function getFileHash(string $path): string;

    public function readFile(string $path): ?string;

    /** @param resource $stream */
    public function saveFile(string $path, $stream): void;

    /** Paths are relative to the H5P directory, e.g. /editor/images/file.png */
    public function moveFile(string $from, string $to): void;

    public function deleteContent(int $contentId): void;

    public function deleteLibrary(string $libraryDirectory): void;

    public function deleteTemporaryFiles(string $path): void;

    public function getLibrarySemantics(string $libraryDirectory): ?string;

    public function getExportPath(string $filename): string;

    public function downloadExport(string $path): Response;
}
