<?php

namespace EscolaLms\HeadlessH5P\Commands;

use EscolaLms\HeadlessH5P\Services\Contracts\H5PFilesServiceContract;
use Illuminate\Console\Command;

class StorageH5PLinkCommand extends Command
{
    /**
     * The console command signature.
     *
     * @var string
     */
    protected $signature = 'h5p:storage-link {--relative : Create the symbolic link using relative paths} {--overwrite : Overwrite files if they existed before}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create the symbolic links for H5P configured for the application';

    /**
     * Execute the console command.
     *
     * @return void
     */
    public function handle(H5PFilesServiceContract $files)
    {
        foreach ($files->getAssetLinks() as $link => $target) {
            if (!$files->publishAsset($link, $target, $this->option('relative'), $this->option('overwrite'))) {
                $this->error("The [$link] link already exists.");
                continue;
            }

            $this->info("The [$link] link has been connected to [$target].");
        }

        $this->info('The links have been created.');
    }
}
