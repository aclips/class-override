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

    /** @var array<string, array{class: string, replace?: array<string, array<string, mixed>>}> */
    private array $config;

    /** @var array<string, string> */
    private array $valueToKey = [];

    /** @var array<string, array{rename: list<string>, parents: array<string, string>, replace: array<string, array<string, mixed>>}>|null */
    private ?array $pathConfigs = null;

    /** @var array<string, string> */
    private array $classState = [];

    /** @var array<string, string> */
    private array $generatedState = [];

    /**
     * @param array<string, array{class: string, replace?: array<string, array<string, mixed>>}> $config
     */
    public function __construct(array $config)
    {
        $this->config = $config;
        $this->finder = new ClassFinder();
        $this->compiler = new ClassCompiler($this->finder);
        $this->cache = new FileCache(FileCache::defaultDirectory());

        foreach ($config as $original => $entry) {
            $this->valueToKey[$entry['class']] = $original;
        }
    }

    public function load(string $class): void
    {
        if ($this->config === []) {
            return;
        }

        if ($this->pathConfigs === null) {
            $this->buildFileMap();
        }

        if (isset($this->config[$class])) {
            $this->overrideOriginal($class);

            return;
        }

        if (isset($this->valueToKey[$class])) {
            $this->overrideOriginal($this->valueToKey[$class]);

            return;
        }

        $path = $this->findSource($class, false);

        if ($path === null || !isset($this->pathConfigs[$path])) {
            return;
        }

        $pathConfig = $this->pathConfigs[$path];

        if ($pathConfig['parents'] !== []) {
            foreach ($pathConfig['parents'] as $mappedOriginal) {
                $this->overrideOriginal($mappedOriginal);
                break;
            }
        } else {
            $this->ensureCombined($path);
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

        $override = $this->config[$original]['class'];

        if ($this->isDeclared($override)) {
            throw new OverrideException(sprintf(
                'Cannot override class "%s": override class "%s" is already declared.',
                $original,
                $override
            ));
        }

        $originalPath = $this->findSource($original, true);
        $overridePath = $this->findSource($override, true);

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

            $overridePathConfig = $this->pathConfigs[$overridePath] ?? null;

            if ($overridePathConfig !== null) {
                foreach ($overridePathConfig['parents'] as $mappedOriginal) {
                    $state = $this->classState[$mappedOriginal] ?? null;

                    if ($mappedOriginal === $original || $state === 'loading' || $state === 'done') {
                        continue;
                    }

                    $this->overrideOriginal($mappedOriginal);
                }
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

    private function buildFileMap(): void
    {
        $this->pathConfigs = [];

        foreach ($this->config as $original => $entry) {
            $override = $entry['class'];

            $originalPath = $this->findSource($original, false);
            if ($originalPath !== null) {
                $this->registerPath($originalPath);
                $this->pathConfigs[$originalPath]['rename'][$original] = true;

                if (isset($entry['replace'])) {
                    $this->pathConfigs[$originalPath]['replace'][$original] = $entry['replace'];
                }
            }

            $overridePath = $this->findSource($override, false);
            if ($overridePath !== null) {
                $this->registerPath($overridePath);
                $this->pathConfigs[$overridePath]['parents'][$override] = $original;
            }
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

            $key = $this->cache->sourceKey($path, [
                'rename' => $pathConfig['rename'],
                'parents' => $pathConfig['parents'],
                'replace' => $pathConfig['replace'],
            ]);
            $generated = $this->cache->file($key);

            if (!is_file($generated)) {
                $code = $this->compiler->compile(
                    $path,
                    $pathConfig['rename'],
                    $pathConfig['parents'],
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

    private function findSource(string $class, bool $required): ?string
    {
        $loaders = $this->composerLoaders();

        foreach ($loaders as $loader) {
            $file = $loader->findFile($class);

            if ($file !== false) {
                return $file;
            }
        }

        if (!$required) {
            return null;
        }

        if ($loaders === []) {
            throw new OverrideException(sprintf(
                'Cannot load class "%s": no Composer ClassLoader is registered in spl_autoload_functions().',
                $class
            ));
        }

        throw new OverrideException(sprintf(
            'Cannot locate the source file for class "%s": no registered Composer ClassLoader could resolve it.',
            $class
        ));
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
