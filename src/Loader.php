<?php

namespace Aclips\ClassOverride;

use Aclips\ClassOverride\Cache\FileCache;
use Aclips\ClassOverride\Compiler\ClassCompiler;
use Aclips\ClassOverride\Compiler\ClassFinder;
use Aclips\ClassOverride\Exception\OverrideException;
use Composer\Autoload\ClassLoader;
use Throwable;

final class Loader
{
    private ClassFinder $finder;

    private ClassCompiler $compiler;

    private FileCache $cache;

    /**
     * @var array<string, array{
     *     original_class_path: string,
     *     override_class_path: string,
     *     replace?: array<string, array<string, mixed>>
     * }>
     */
    private array $config;

    /** @var array<string, array{0: string, 1: string}> original FQCN => [original path, override path] */
    private array $pathInfos = [];

    /** @var array<string, array{rename: list<string>, parents: array<string, string>, replace: array<string, array<string, mixed>>}>|null */
    private ?array $pathConfigs = null;

    /** @var array<string, list<string>> override file path => original FQCNs using it */
    private array $overridePathToOriginals = [];

    /** @var array<string, string> original FQCN => discovered override FQCN */
    private array $discovered = [];

    /** @var array<string, string> */
    private array $classState = [];

    /** @var array<string, string> */
    private array $generatedState = [];

    /**
     * @param array<string, array{
     *     original_class_path: string,
     *     override_class_path: string,
     *     replace?: array<string, array<string, mixed>>
     * }> $config
     */
    public function __construct(array $config)
    {
        $this->config = $config;
        $this->finder = new ClassFinder();
        $this->compiler = new ClassCompiler($this->finder);
        $this->cache = new FileCache(FileCache::defaultDirectory());
    }

    public function load(string $class): void
    {
        if ($this->config === []) {
            return;
        }

        if ($this->pathConfigs === null) {
            $this->buildPaths();
        }

        if (isset($this->config[$class])) {
            $this->overrideOriginal($class);

            return;
        }

        $path = $this->findSource($class);

        if ($path === null) {
            return;
        }

        if (isset($this->overridePathToOriginals[$path])) {
            foreach ($this->overridePathToOriginals[$path] as $mappedOriginal) {
                $this->overrideOriginal($mappedOriginal);
                break;
            }
        } elseif (isset($this->pathConfigs[$path])) {
            $this->ensureCombined($path);
        } else {
            return;
        }

        if (!$this->isDeclared($class)) {
            throw new OverrideException(sprintf(
                'Class "%s" in file "%s" was not declared by the generated source; '
                . 'it may be declared conditionally.',
                $class,
                $path
            ));
        }
    }

    private function overrideOriginal(string $original): void
    {
        $state = $this->classState[$original] ?? null;

        if ($state === 'done') {
            return;
        }

        if ($state === 'loading') {
            throw new OverrideException(sprintf(
                'Reentrant load of class "%s" while its override is being initialized.',
                $original
            ));
        }

        $this->assertNotDeclared($original);

        [$originalPath, $overridePath] = $this->pathInfos[$original];
        $override = $this->discoverOverrideClass($original);

        $this->classState[$original] = 'loading';

        try {
            $virtual = ClassCompiler::virtualFqcn($original);

            $this->finder->find($originalPath, $original);
            $this->ensureCombined($originalPath);

            if (!class_exists($virtual, false)) {
                throw new OverrideException(sprintf(
                    'Virtual class "%s" was not declared by generated source "%s" for class "%s".',
                    $virtual,
                    $originalPath,
                    $original
                ));
            }

            foreach ($this->overridePathToOriginals[$overridePath] ?? [] as $mappedOriginal) {
                $mappedState = $this->classState[$mappedOriginal] ?? null;

                if (
                    $mappedOriginal === $original
                    || $mappedState === 'loading'
                    || $mappedState === 'done'
                ) {
                    continue;
                }

                $this->overrideOriginal($mappedOriginal);
            }

            $this->ensureCombined($overridePath);

            if (!class_exists($override, false)) {
                throw new OverrideException(sprintf(
                    'Override class "%s" was not declared by generated source "%s".',
                    $override,
                    $overridePath
                ));
            }

            if (!class_alias($override, $original)) {
                throw new OverrideException(sprintf(
                    'Cannot register class "%s" under the name "%s": class_alias() failed.',
                    $override,
                    $original
                ));
            }
        } catch (Throwable $e) {
            unset($this->classState[$original]);

            throw $e;
        }

        $this->classState[$original] = 'done';
    }

    private function discoverOverrideClass(string $original): string
    {
        if (!isset($this->discovered[$original])) {
            [, $overridePath] = $this->pathInfos[$original];

            $this->discovered[$original] = $this->compiler->discoverChildClass(
                $overridePath,
                $original
            );
        }

        return $this->discovered[$original];
    }

    private function assertNotDeclared(string $name): void
    {
        if (class_exists($name, false)) {
            throw new OverrideException(sprintf(
                'Cannot override class "%s": the class is already declared. '
                . 'Initialize ClassOverride before the target class is loaded.',
                $name
            ));
        }

        if (interface_exists($name, false)) {
            throw new OverrideException(sprintf(
                'Cannot override "%s": the name is already declared as an interface.',
                $name
            ));
        }

        if (trait_exists($name, false)) {
            throw new OverrideException(sprintf(
                'Cannot override "%s": the name is already declared as a trait.',
                $name
            ));
        }

        if (enum_exists($name, false)) {
            throw new OverrideException(sprintf(
                'Cannot override "%s": the name is already declared as an enum.',
                $name
            ));
        }
    }

    private function isDeclared(string $name): bool
    {
        return class_exists($name, false)
            || interface_exists($name, false)
            || trait_exists($name, false)
            || enum_exists($name, false);
    }

    private function buildPaths(): void
    {
        $this->pathConfigs = [];
        $this->overridePathToOriginals = [];

        foreach ($this->config as $original => $entry) {
            $originalPath = realpath($entry['original_class_path'])
                ?: $entry['original_class_path'];
            $overridePath = realpath($entry['override_class_path'])
                ?: $entry['override_class_path'];

            $this->pathInfos[$original] = [$originalPath, $overridePath];

            $this->registerPath($originalPath);
            $this->pathConfigs[$originalPath]['rename'][$original] = true;

            if (isset($entry['replace'])) {
                $this->pathConfigs[$originalPath]['replace'][$original] = $entry['replace'];
            }

            $this->registerPath($overridePath);
            $this->overridePathToOriginals[$overridePath][] = $original;
        }

        foreach ($this->pathConfigs as &$pathConfig) {
            $pathConfig['rename'] = array_keys($pathConfig['rename']);
        }

        unset($pathConfig);
    }

    private function registerPath(string $path): void
    {
        if (!isset($this->pathConfigs[$path])) {
            $this->pathConfigs[$path] = [
                'rename' => [],
                'parents' => [],
                'replace' => [],
            ];
        }
    }

    /**
     * @return array<string, string> override child FQCN => original FQCN
     */
    private function parentsForPath(string $path): array
    {
        $parents = [];

        foreach ($this->overridePathToOriginals[$path] ?? [] as $original) {
            $parents[$this->discoverOverrideClass($original)] = $original;
        }

        return $parents;
    }

    private function ensureCombined(string $path): void
    {
        $state = $this->generatedState[$path] ?? null;

        if ($state === 'failed') {
            throw new OverrideException(sprintf(
                'Generated class source for "%s" failed to load earlier in this process '
                . 'and will not be retried.',
                $path
            ));
        }

        if ($state !== null) {
            return;
        }

        $this->generatedState[$path] = 'including';
        $generated = null;

        try {
            $pathConfig = $this->pathConfigs[$path] ?? null;

            if ($pathConfig === null) {
                throw new OverrideException(sprintf(
                    'Source file "%s" is not registered for class overriding.',
                    $path
                ));
            }

            $parents = $this->parentsForPath($path);

            $key = $this->cache->sourceKey($path, [
                'rename' => $pathConfig['rename'],
                'parents' => $parents,
                'replace' => $pathConfig['replace'],
            ]);
            $generated = $this->cache->file($key);

            if (!is_file($generated)) {
                $code = $this->compiler->compile(
                    $path,
                    $pathConfig['rename'],
                    $parents,
                    $pathConfig['replace']
                );
                $generated = $this->cache->write($key, $code);
            }

            if (!is_readable($generated)) {
                throw new OverrideException(sprintf(
                    'Generated class source "%s" is not readable.',
                    $generated
                ));
            }
        } catch (Throwable $e) {
            unset($this->generatedState[$path]);

            throw $e;
        }

        try {
            $this->cache->verifyOwnership($generated);
            require $generated;
        } catch (Throwable $e) {
            $this->generatedState[$path] = 'failed';

            if ($e instanceof OverrideException) {
                throw $e;
            }

            throw new OverrideException(sprintf(
                'Generated class source "%s" for source file "%s" failed to load: %s',
                $generated,
                $path,
                $e->getMessage()
            ), 0, $e);
        }

        $this->generatedState[$path] = 'done';
    }

    /**
     * Resolves the source file of a class through the registered Composer
     * loaders, if any. Returns null when no loader can resolve the class or
     * when no Composer loader is registered at all; configured classes do not
     * depend on this lookup, because their paths come from the configuration.
     */
    private function findSource(string $class): ?string
    {
        foreach ($this->composerLoaders() as $loader) {
            $file = $loader->findFile($class);

            if ($file !== false) {
                return realpath($file) ?: $file;
            }
        }

        return null;
    }

    /**
     * @return list<ClassLoader>
     */
    private function composerLoaders(): array
    {
        $loaders = [];

        foreach (spl_autoload_functions() as $function) {
            if (is_array($function) && isset($function[0]) && $function[0] instanceof ClassLoader) {
                $loaders[] = $function[0];
            }
        }

        return $loaders;
    }
}
