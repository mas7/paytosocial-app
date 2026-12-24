<?php

namespace App\Modules\Media\Console\Commands;

use App\Modules\Media\Actions\ImportLocalMedia as Import;
use Illuminate\Console\Command;
use RuntimeException;

class ImportLocalMedia extends Command
{
    protected $signature = 'media:import-local';

    protected $description = 'Copy and verify local uploads in object storage without deleting originals';

    public function handle(Import $import): int
    {
        try {
            $this->info('Verified '.$import->execute().' files in object storage. Local originals retained.');

            return self::SUCCESS;
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
