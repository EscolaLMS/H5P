<?php

namespace EscolaLms\HeadlessH5P\Commands;

use EscolaLms\HeadlessH5P\Services\Contracts\H5PFilesServiceContract;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class StorageH5PCopyStorageCommand extends Command
{
    /**
     * The console command signature.
     *
     * @var string
     */
    protected $signature = 'h5p:storage-copy';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Copy local H5P storage to s3 and after delete files from local storage';

    /**
     * Execute the console command.
     *
     * @return void
     */
    public function handle(H5PFilesServiceContract $files)
    {
        $link = Storage::path('h5p');
        $target = storage_path('app/h5p');

        if (!$files->moveFromLocalStorage()) {
            $this->error('The default disk is not s3, files have not been copied.');

            return;
        }

        $this->info("The files [$target] have been copied to [$link].");
    }
}
