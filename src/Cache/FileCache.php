<?php

namespace Aclips\ClassOverride\Cache;

use Aclips\ClassOverride\Compiler\ClassCompiler;
use Aclips\ClassOverride\Exception\OverrideException;
use Composer\InstalledVersions;

final class FileCache
{
    public function __construct(private string $directory)
    {
    }

    public static function defaultDirectory(): string
    {
        return sys_get_temp_dir() . '/aclips-class-override-' . (int) getmyuid();
    }

    /**
     * Builds a cache key from the real path and content hash of the source
     * file, the compile inputs (configured class names and replace settings)
     * and the versions of the compiler, PHP and nikic/php-parser.
     *
     * @param array<string, mixed> $compileFactors
     */
    public function sourceKey(string $sourcePath, array $compileFactors): string
    {
        $realPath = realpath($sourcePath);

        if ($realPath === false) {
            throw new OverrideException(sprintf(
                'Cannot resolve the real path of source file "%s" for the cache key.',
                $sourcePath
            ));
        }

        $contentHash = hash_file('sha256', $sourcePath);

        if ($contentHash === false) {
            throw new OverrideException(sprintf(
                'Cannot read source file "%s" for the cache key.',
                $sourcePath
            ));
        }

        $factors = [
            'source' => $realPath,
            'sourceHash' => $contentHash,
            'compile' => $compileFactors,
            'compiler' => ClassCompiler::VERSION,
            'php' => PHP_VERSION,
            'parser' => self::parserVersion(),
        ];

        return hash('sha256', json_encode($factors, JSON_THROW_ON_ERROR));
    }

    public function file(string $key): string
    {
        return $this->directory . '/' . $key . '.php';
    }

    /**
     * Writes the contents to the cache file for the key atomically and
     * returns the final file path.
     */
    public function write(string $key, string $contents): string
    {
        $file = $this->file($key);

        if (is_file($file)) {
            $this->verifyOwnership($file);

            return $file;
        }

        if (
            !is_dir($this->directory)
            && !@mkdir($this->directory, 0777, true)
            && !is_dir($this->directory)
        ) {
            throw new OverrideException(sprintf(
                'Cannot create cache directory "%s".',
                $this->directory
            ));
        }

        $directoryOwner = fileowner($this->directory);

        if ($directoryOwner === false || $directoryOwner !== getmyuid()) {
            throw new OverrideException(sprintf(
                'Cache directory "%s" is not owned by the current user.',
                $this->directory
            ));
        }

        $temporary = $file . '.' . bin2hex(random_bytes(8)) . '.tmp';
        $written = @file_put_contents($temporary, $contents);

        if ($written === false || $written !== strlen($contents)) {
            @unlink($temporary);

            throw new OverrideException(sprintf(
                'Cannot write cache file "%s".',
                $temporary
            ));
        }

        if (!rename($temporary, $file)) {
            @unlink($temporary);

            throw new OverrideException(sprintf(
                'Cannot move cache file to "%s".',
                $file
            ));
        }

        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }

        return $file;
    }

    /**
     * Ensures the file exists and belongs to the current user before it is
     * loaded. Generated files live in a shared temporary directory, so a file
     * created by another user must never be required.
     */
    public function verifyOwnership(string $file): void
    {
        $owner = is_file($file) ? @fileowner($file) : false;

        if ($owner === false || $owner !== getmyuid()) {
            throw new OverrideException(sprintf(
                'Cache file "%s" is missing or not owned by the current user '
                . 'and will not be loaded.',
                $file
            ));
        }
    }

    private static function parserVersion(): string
    {
        if (
            class_exists(InstalledVersions::class)
            && InstalledVersions::isInstalled('nikic/php-parser')
        ) {
            return InstalledVersions::getVersion('nikic/php-parser') ?? 'unknown';
        }

        return 'unknown';
    }
}
