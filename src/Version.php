<?php
declare(strict_types=1);

namespace Crastlin\LaravelAnnotation;

/**
 * Package version metadata.
 *
 * This class is the single source of truth for the release version. The
 * `annotation:version` command reads from here, and the README files are
 * kept in sync with the VERSION constant.
 */
final class Version
{
    public const VERSION = 'v2.0.8beta';

    public const REQUIRES_PHP = '>=8.2';

    public const REQUIRES_LARAVEL = '^12.0';

    public static function get(): string
    {
        return self::VERSION;
    }

    /**
     * Structured version information (used by `annotation:version --json`).
     *
     * @return array{version: string, php: string, laravel: string}
     */
    public static function info(): array
    {
        return [
            'version' => self::VERSION,
            'php' => self::REQUIRES_PHP,
            'laravel' => self::REQUIRES_LARAVEL,
        ];
    }
}
