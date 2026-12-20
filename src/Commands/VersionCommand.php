<?php
declare(strict_types=1);

namespace Crastlin\LaravelAnnotation\Commands;

use Crastlin\LaravelAnnotation\Version;
use Illuminate\Console\Command;

class VersionCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'annotation:version
                            {--json : Output version information as JSON}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Display the current laravel-annotation package version';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $info = Version::info();

        if ($this->option('json')) {
            $this->line(json_encode($info, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
            return self::SUCCESS;
        }

        $this->info(Version::get());
        $this->line('Requires PHP ' . $info['php'] . ' / Laravel ' . $info['laravel']);

        return self::SUCCESS;
    }
}
