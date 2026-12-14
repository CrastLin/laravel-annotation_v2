<?php
declare(strict_types=1);

namespace Crastlin\LaravelAnnotation\Commands;

use Crastlin\LaravelAnnotation\Annotation\Annotation;
use Crastlin\LaravelAnnotation\Annotation\RouteAnnotation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;

class VerifyCommand extends Command
{

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'annotation:verify
                            {--limit=20 : Maximum number of differences to print}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Verify that generated route caches are up to date with the source annotations';

    /**
     * Execute the console command.
     * @throws \Throwable
     */
    public function handle(): int
    {
        $config = config('annotation');
        $base = rtrim($config['annotation_path'] ?? 'data', '/');
        $realDir = base_path("{$base}/routes");

        if (!is_dir($realDir)) {
            $this->error("No generated route cache found at {$realDir}. Run `php artisan annotation:route` first.");
            return self::FAILURE;
        }

        // Build into a throw-away directory so the real cache is never touched.
        $tempRelative = 'storage/framework/annotation-verify-' . str_replace('.', '', uniqid('', true));
        $config['annotation_path'] = $tempRelative;
        $tempDir = base_path("{$tempRelative}/routes");
        File::ensureDirectoryExists(dirname($tempDir));

        try {
            Annotation::scanAnnotation([RouteAnnotation::class], $config);
            $differences = $this->compare($realDir, $tempDir);
        } catch (\Throwable $e) {
            $this->error('Verification failed while rebuilding annotations: ' . $e->getMessage());
            return self::FAILURE;
        } finally {
            File::deleteDirectory(base_path($tempRelative));
        }

        if (empty($differences)) {
            $this->info('Annotation route cache is up to date.');
            return self::SUCCESS;
        }

        $limit = max(1, (int)$this->option('limit'));
        foreach (array_slice($differences, 0, $limit) as $difference) {
            $this->warn($difference);
        }
        if (count($differences) > $limit) {
            $this->warn('... and ' . (count($differences) - $limit) . ' more difference(s).');
        }
        $this->error('Annotation route cache is stale. Run `php artisan annotation:route` to regenerate it.');

        return self::FAILURE;
    }

    /**
     * Compare two generated cache directories.
     *
     * @return list<string>
     */
    protected function compare(string $realDir, string $tempDir): array
    {
        $existing = $this->flatten($realDir);
        $expected = $this->flatten($tempDir);
        $differences = [];

        foreach ($expected as $relative => $file) {
            if (!isset($existing[$relative])) {
                $differences[] = "+ {$relative} (missing in generated cache)";
                continue;
            }
            $realPath = $existing[$relative]->getPathname();
            $expectedPath = $file->getPathname();
            if ($this->normalize((string)file_get_contents($realPath)) !== $this->normalize((string)file_get_contents($expectedPath))) {
                $differences[] = "~ {$relative} (" . $this->firstDifference($realPath, $expectedPath) . ')';
            }
        }

        foreach ($existing as $relative => $file) {
            if (!isset($expected[$relative])) {
                $differences[] = "- {$relative} (no longer generated)";
            }
        }

        return $differences;
    }

    /**
     * @return array<string, SplFileInfo>
     */
    protected function flatten(string $directory): array
    {
        $files = [];
        foreach (File::allFiles($directory) as $file) {
            $files[str_replace('\\', '/', $file->getRelativePathname())] = $file;
        }
        ksort($files);

        return $files;
    }

    /**
     * Ignore the build date banner, which changes at midnight and is not content.
     */
    protected function normalize(string $content): string
    {
        $content = preg_replace('/\* @Date \d{4}-\d{2}-\d{2}/', '* @Date <date>', $content) ?? $content;

        return str_replace("\r\n", "\n", $content);
    }

    protected function firstDifference(string $realPath, string $expectedPath): string
    {
        $real = explode("\n", $this->normalize((string)file_get_contents($realPath)));
        $expected = explode("\n", $this->normalize((string)file_get_contents($expectedPath)));
        $max = max(count($real), count($expected));

        for ($i = 0; $i < $max; $i++) {
            $left = $real[$i] ?? '<missing line>';
            $right = $expected[$i] ?? '<missing line>';
            if ($left !== $right) {
                $line = $i + 1;
                return "first difference at line {$line}: expected " . $this->excerpt($right) . ', got ' . $this->excerpt($left);
            }
        }

        return 'content differs';
    }

    protected function excerpt(string $line): string
    {
        $line = trim($line);

        return '"' . (strlen($line) > 80 ? substr($line, 0, 77) . '...' : $line) . '"';
    }
}
