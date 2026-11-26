<?php

namespace Aclips\ClassOverride;

use Aclips\ClassOverride\Exception\OverrideException;
use Throwable;

final class Override
{
    private const VISIBILITIES = ['public', 'protected', 'private'];

    /**
     * @var array<string, array{
     *     original_class_path: string,
     *     override_class_path: string,
     *     replace?: array<string, array<string, mixed>>
     * }>|null
     */
    private static ?array $config = null;

    private static ?Loader $loader = null;

    public static function init(string $configPath): void
    {
        $config = self::readConfig($configPath);

        if (self::$loader !== null) {
            if (self::$config === $config) {
                return;
            }

            throw new OverrideException(
                'ClassOverride is already initialized with a different configuration.'
            );
        }

        self::assertTargetsNotDeclared($config, $configPath);
        self::assertSourcesValid($config);

        self::$config = $config;
        self::$loader = new Loader($config);

        spl_autoload_register([self::$loader, 'load'], true, true);
    }

    /**
     * @return array<string, array{
     *     original_class_path: string,
     *     override_class_path: string,
     *     replace?: array<string, array<string, mixed>>
     * }>
     */
    private static function readConfig(string $configPath): array
    {
        if (!is_file($configPath) || !is_readable($configPath)) {
            throw new OverrideException(sprintf(
                'Override config file does not exist or is not readable: %s',
                $configPath
            ));
        }

        try {
            $config = (static function (string $path): mixed {
                return require $path;
            })($configPath);
        } catch (Throwable $e) {
            throw new OverrideException(sprintf(
                'Override config file threw an exception: %s',
                $configPath
            ), 0, $e);
        }

        if (!is_array($config)) {
            throw new OverrideException(sprintf(
                'Override config file must return an array, got %s: %s',
                get_debug_type($config),
                $configPath
            ));
        }

        self::validateConfig($config, $configPath);

        return $config;
    }

    /**
     * @param array<string, array{
     *     original_class_path: string,
     *     override_class_path: string,
     *     replace?: array<string, array<string, mixed>>
     * }> $config
     */
    private static function assertTargetsNotDeclared(array $config, string $configPath): void
    {
        foreach (array_keys($config) as $original) {
            if (class_exists($original, false)) {
                throw new OverrideException(sprintf(
                    'Cannot initialize ClassOverride: class "%s" is already declared '
                    . '(config "%s"). Initialize ClassOverride before the class is loaded.',
                    $original,
                    $configPath
                ));
            }

            if (interface_exists($original, false)) {
                throw new OverrideException(sprintf(
                    'Cannot initialize ClassOverride: "%s" is already declared as an interface (config "%s").',
                    $original,
                    $configPath
                ));
            }

            if (trait_exists($original, false)) {
                throw new OverrideException(sprintf(
                    'Cannot initialize ClassOverride: "%s" is already declared as a trait (config "%s").',
                    $original,
                    $configPath
                ));
            }

            if (enum_exists($original, false)) {
                throw new OverrideException(sprintf(
                    'Cannot initialize ClassOverride: "%s" is already declared as an enum (config "%s").',
                    $original,
                    $configPath
                ));
            }
        }
    }

    /**
     * Verifies that every configured source file contains the original class
     * and a class extending it, so configuration errors surface at
     * initialization instead of the first load.
     *
     * @param array<string, array{
     *     original_class_path: string,
     *     override_class_path: string,
     *     replace?: array<string, array<string, mixed>>
     * }> $config
     */
    private static function assertSourcesValid(array $config): void
    {
        $finder = new Compiler\ClassFinder();
        $compiler = new Compiler\ClassCompiler($finder);

        foreach ($config as $original => $entry) {
            $finder->find($entry['original_class_path'], $original);
            $compiler->discoverChildClass($entry['override_class_path'], $original);
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function validateConfig(array $config, string $configPath): void
    {
        foreach ($config as $original => $entry) {
            if (!is_string($original)) {
                throw new OverrideException(sprintf(
                    'Override config entry key must be a fully qualified class name, got %s with value %s: %s',
                    get_debug_type($original),
                    var_export($original, true),
                    $configPath
                ));
            }

            if (!self::isValidClassName($original)) {
                throw new OverrideException(sprintf(
                    'Override config entry key must be a fully qualified class name, got "%s": %s',
                    $original,
                    $configPath
                ));
            }

            if (!is_array($entry)) {
                throw new OverrideException(sprintf(
                    'Override config entry for "%s" must be an array, got %s: %s',
                    $original,
                    get_debug_type($entry),
                    $configPath
                ));
            }

            foreach ($entry as $key => $value) {
                if ($key !== 'original_class_path' && $key !== 'override_class_path' && $key !== 'replace') {
                    throw new OverrideException(sprintf(
                        'Unknown key %s in override config entry for "%s": %s',
                        is_string($key) ? "'$key'" : var_export($key, true),
                        $original,
                        $configPath
                    ));
                }
            }

            foreach (['original_class_path', 'override_class_path'] as $pathKey) {
                if (!array_key_exists($pathKey, $entry)) {
                    throw new OverrideException(sprintf(
                        'Override config entry for "%s" is missing required key \'%s\': %s',
                        $original,
                        $pathKey,
                        $configPath
                    ));
                }

                self::assertSourcePath($entry[$pathKey], $pathKey, $original, $configPath);
            }

            if (!array_key_exists('replace', $entry)) {
                continue;
            }

            self::validateReplace($entry['replace'], $original, $configPath);
        }
    }

    private static function assertSourcePath(
        mixed $path,
        string $pathKey,
        string $original,
        string $configPath
    ): void {
        if (!is_string($path) || $path === '') {
            throw new OverrideException(sprintf(
                'Key "%s" in override config entry for "%s" must be a non-empty string path, got %s: %s',
                $pathKey,
                $original,
                get_debug_type($path),
                $configPath
            ));
        }

        if (!is_file($path) || !is_readable($path)) {
            throw new OverrideException(sprintf(
                'Key "%s" in override config entry for "%s" must point to a readable file: %s (config "%s")',
                $pathKey,
                $original,
                $path,
                $configPath
            ));
        }
    }

    private static function validateReplace(mixed $replace, string $original, string $configPath): void
    {
        if (!is_array($replace)) {
            throw new OverrideException(sprintf(
                'Override config "replace" for "%s" must be an array, got %s: %s',
                $original,
                get_debug_type($replace),
                $configPath
            ));
        }

        foreach ($replace as $method => $settings) {
            if (!is_string($method) || !self::isValidMethodName($method)) {
                throw new OverrideException(sprintf(
                    'Invalid method name in "replace" for "%s", got %s: %s',
                    $original,
                    is_string($method) ? "\"$method\"" : get_debug_type($method),
                    $configPath
                ));
            }

            if (!is_array($settings)) {
                throw new OverrideException(sprintf(
                    'Replace settings for method "%s" of "%s" must be an array, got %s: %s',
                    $method,
                    $original,
                    get_debug_type($settings),
                    $configPath
                ));
            }

            foreach ($settings as $key => $value) {
                if ($key !== 'visibility') {
                    throw new OverrideException(sprintf(
                        'Unknown key %s in replace settings for method "%s" of "%s": %s',
                        is_string($key) ? "'$key'" : var_export($key, true),
                        $method,
                        $original,
                        $configPath
                    ));
                }
            }

            if (!array_key_exists('visibility', $settings)) {
                throw new OverrideException(sprintf(
                    'Replace settings for method "%s" of "%s" are missing required key \'visibility\': %s',
                    $method,
                    $original,
                    $configPath
                ));
            }

            if (
                !is_string($settings['visibility'])
                || !in_array($settings['visibility'], self::VISIBILITIES, true)
            ) {
                throw new OverrideException(sprintf(
                    'Invalid visibility %s for method "%s" of "%s": allowed values are public, protected, private: %s',
                    is_string($settings['visibility'])
                        ? "\"{$settings['visibility']}\""
                        : get_debug_type($settings['visibility']),
                    $method,
                    $original,
                    $configPath
                ));
            }
        }
    }

    private static function isValidClassName(string $name): bool
    {
        if ($name === '') {
            return false;
        }

        foreach (explode('\\', $name) as $segment) {
            if (!preg_match('/^[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*$/', $segment)) {
                return false;
            }
        }

        return true;
    }

    private static function isValidMethodName(string $name): bool
    {
        return (bool) preg_match('/^[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*$/', $name);
    }
}
