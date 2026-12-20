<?php
declare(strict_types=1);

namespace Crastlin\LaravelAnnotation\Commands;

use Crastlin\LaravelAnnotation\Annotation\Annotation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ClearCommand extends Command
{

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'annotation:clear
                            {--dry-run : List the cache paths without deleting them}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Clear generated annotation caches (routes, proxies, injection metadata)';

    /**
     * Generated cache directories created by this package.
     *
     * @var list<string>
     */
    protected array $targets = ['routes', 'proxies', 'inject', 'nodes'];

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $config = config('annotation');
        $basePath = rtrim(Annotation::getAnnotationPath('', $config), '/');
        $dryRun = (bool)$this->option('dry-run');
        $removed = 0;

        foreach ($this->targets as $target) {
            $path = "{$basePath}/{$target}";
            if (!is_dir($path)) {
                continue;
            }
            $files = count(File::allFiles($path));
            if ($dryRun) {
                $this->line("would remove {$path} ({$files} files)");
                $removed++;
                continue;
            }
            if (File::deleteDirectory($path)) {
                $this->info("removed {$path} ({$files} files)");
                $removed++;
            } else {
                $this->error("failed to remove {$path}");
            }
        }

        if ($removed === 0) {
            $this->info('Nothing to clear: no generated annotation cache found.');
            return self::SUCCESS;
        }

        $this->info($dryRun
            ? "Dry run finished: {$removed} cache director" . ($removed === 1 ? 'y' : 'ies') . ' would be removed.'
            : "Annotation cache cleared: {$removed} director" . ($removed === 1 ? 'y' : 'ies') . ' removed.');

        // 同时清理 Laravel 编译路由缓存，避免 clear+route 后仍 serve 旧路由（原 M11）。
        if (!$dryRun) {
            $this->call('route:clear');
        }

        return self::SUCCESS;
    }
}
