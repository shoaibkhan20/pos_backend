<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ServeClean extends Command
{
    protected $signature = 'serve:clean
                            {--host=127.0.0.1 : The host address to serve the application on}
                            {--port=8000 : The port to serve the application on}
                            {--force : forced cleaning without confirmation}';

    protected $description = 'Clear Laravel caches,  and start the development server';

    public function handle(): int
    {
        if (! app()->environment('local')) {
            $this->error('The serve:clean command can only run in the local environment.');

            return self::FAILURE;
        }

        $this->info('Clearing application, configuration, route, event, view, and compiled caches...');

        if ($this->call('optimize:clear') !== self::SUCCESS) {
            $this->error('Laravel cache cleanup failed.');

            return self::FAILURE;
        }

        $migrationDirectory = database_path('migrations');
        $migrationFiles = File::glob($migrationDirectory.'/*.php');

        if ($migrationFiles !== []) {

            if (! $this->option('force') && ! $this->confirm('Start the server?')) {
                $this->info('Operation cancelled.');

                return self::SUCCESS;
            }

            foreach ($migrationFiles as $migrationFile) {
                File::delete($migrationFile);
            }
        } 
        return $this->call('serve', [
            '--host' => $this->option('host'),
            '--port' => $this->option('port'),
        ]);
    }
}
