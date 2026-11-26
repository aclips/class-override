<?php

namespace Aclips\ClassOverride\Tests;

use Aclips\ClassOverride\Cache\FileCache;
use Aclips\ClassOverride\Compiler\ClassCompiler;
use Aclips\ClassOverride\Exception\OverrideException;
use Aclips\ClassOverride\Loader;
use Aclips\ClassOverride\Override;
use Aclips\ClassOverride\Tests\Fixtures\Original\BasicClass;
use Aclips\ClassOverride\Tests\Fixtures\Original\BaseClass;
use Aclips\ClassOverride\Tests\Fixtures\Original\FinalMethodClass;
use Aclips\ClassOverride\Tests\Fixtures\Original\HostClass;
use Aclips\ClassOverride\Tests\Fixtures\Original\MultiA;
use Aclips\ClassOverride\Tests\Fixtures\Original\MultiB;
use Aclips\ClassOverride\Tests\Fixtures\Original\MultiSibling;
use Aclips\ClassOverride\Tests\Fixtures\Original\PrivateClass;
use Aclips\ClassOverride\Tests\Fixtures\Original\ReplaceableClass;
use Aclips\ClassOverride\Tests\Fixtures\Original\SameOriginal;
use Aclips\ClassOverride\Tests\Fixtures\Original\SameOverride;
use Aclips\ClassOverride\Tests\Fixtures\Original\SecondClass;
use Aclips\ClassOverride\Tests\Fixtures\Original\SiblingBase;
use Aclips\ClassOverride\Tests\Fixtures\Original\Throwing;
use Aclips\ClassOverride\Tests\Fixtures\Override\BaseOverride;
use Aclips\ClassOverride\Tests\Fixtures\Override\BasicOverride;
use Aclips\ClassOverride\Tests\Fixtures\Override\ExtraOverride;
use Aclips\ClassOverride\Tests\Fixtures\Override\FinalMethodOverride;
use Aclips\ClassOverride\Tests\Fixtures\Override\HostHelper;
use Aclips\ClassOverride\Tests\Fixtures\Override\HostOverride;
use Aclips\ClassOverride\Tests\Fixtures\Override\MultiAOverride;
use Aclips\ClassOverride\Tests\Fixtures\Override\MultiBOverride;
use Aclips\ClassOverride\Tests\Fixtures\Override\PrivateOverride;
use Aclips\ClassOverride\Tests\Fixtures\Override\ReplaceableOverride;
use Aclips\ClassOverride\Tests\Fixtures\Override\SecondOverride;
use Aclips\ClassOverride\Tests\Fixtures\Override\SiblingBaseOverride;
use Aclips\ClassOverride\Tests\Fixtures\Override\ThrowingOverride;
use Aclips\ClassOverride\Tests\Fixtures\Override\WrongParentOverride;
use PHPUnit\Framework\TestCase;

final class LoaderTest extends TestCase
{
    /** @var list<string> */
    private array $configFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->configFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    /**
     * @param array<string, string> $map original FQCN => override FQCN
     * @param array<string, array<string, mixed>> $replace original FQCN => replace map
     */
    private function initWith(array $map, array $replace = []): void
    {
        $config = [];
        foreach ($map as $original => $override) {
            $config[$original] = ['class' => $override];

            if (isset($replace[$original])) {
                $config[$original]['replace'] = $replace[$original];
            }
        }

        $path = sys_get_temp_dir() . '/class-override-e2e-' . uniqid('', true) . '.php';
        file_put_contents($path, '<?php return ' . var_export($config, true) . ';');
        $this->configFiles[] = $path;

        Override::init($path);
    }

    public function testLoadIgnoresClassesNotInConfig(): void
    {
        $loader = new Loader([
            'Vendor\\Package\\Target' => ['class' => 'App\\Override\\Target'],
        ]);

        $loader->load('Unknown\\Package\\Thing');

        $this->assertFalse(class_exists('Unknown\\Package\\Thing', false));
        $this->addToAssertionCount(1);
    }

    public function testLoadThrowsWhenTargetClassAlreadyDeclared(): void
    {
        require_once __DIR__ . '/Fixtures/Original/AlreadyDeclared.php';
        $target = \Aclips\ClassOverride\Tests\Fixtures\Original\AlreadyDeclared::class;

        $loader = new Loader([
            $target => ['class' => 'App\\Override\\Target'],
        ]);

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage($target);

        $loader->load($target);
    }

    public function testLoadThrowsWhenTargetNameIsDeclaredAsInterface(): void
    {
        $loader = new Loader([
            \Countable::class => ['class' => 'App\\Override\\Target'],
        ]);

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('interface');

        $loader->load(\Countable::class);
    }

    public function testLoadThrowsWhenTargetNameIsDeclaredAsTrait(): void
    {
        require_once __DIR__ . '/Fixtures/Original/DeclaredTrait.php';
        $target = \Aclips\ClassOverride\Tests\Fixtures\Original\DeclaredTrait::class;

        $loader = new Loader([
            $target => ['class' => 'App\\Override\\Target'],
        ]);

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('trait');

        $loader->load($target);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testBasicOverrideEndToEnd(): void
    {
        $this->initWith([BasicClass::class => BasicOverride::class]);

        $this->assertFalse(class_exists(BasicClass::class, false));
        $this->assertFalse(class_exists(BasicOverride::class, false));

        $object = new BasicClass('bob');

        $this->assertInstanceOf(BasicOverride::class, $object);
        $this->assertInstanceOf(BasicClass::class, $object);
        $this->assertSame('override:orig-hello', $object->hello());
        $this->assertSame('orig-secret', $object->callSecret());
        $this->assertSame('bob', $object->name());
        $this->assertSame(42, $object->baseValue());
        $this->assertSame('trait', $object->traitLabel());
        $this->assertSame(BasicClass::KIND, 'basic');
        $this->assertSame('override-make:orig-make', BasicClass::make());
        $this->assertSame(
            ClassCompiler::virtualFqcn(BasicClass::class),
            $object->selfName()
        );
        $this->assertSame(BasicOverride::class, $object->staticName());
        $this->assertSame(
            ClassCompiler::virtualFqcn(BasicClass::class),
            $object->magicClass()
        );
        $this->assertInstanceOf(
            ClassCompiler::virtualFqcn(BasicClass::class),
            $object->makeSelf()
        );

        $direct = new BasicOverride();
        $this->assertInstanceOf(BasicClass::class, $direct);

        $this->assertTrue(class_exists(BasicClass::class, true));
        $this->assertSame('override:orig-hello', (new BasicClass())->hello());
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testMultipleIndependentOverrides(): void
    {
        $this->initWith([
            BasicClass::class => BasicOverride::class,
            SecondClass::class => SecondOverride::class,
        ]);

        $this->assertSame('override:orig-hello', (new BasicClass())->hello());
        $this->assertSame(11, (new SecondClass())->value());
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testSiblingLoadsAfterOverride(): void
    {
        $this->initWith([
            MultiA::class => MultiAOverride::class,
            MultiB::class => MultiBOverride::class,
        ]);

        $this->assertSame('A-o', (new MultiA())->who());
        $this->assertSame('B-o', (new MultiB())->who());
        $this->assertTrue(class_exists(MultiSibling::class, true));
        $this->assertSame('sibling', (new MultiSibling())->who());
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testSiblingLoadsBeforeOverride(): void
    {
        $this->initWith([
            MultiA::class => MultiAOverride::class,
            MultiB::class => MultiBOverride::class,
        ]);

        $this->assertTrue(class_exists(MultiSibling::class, true));
        $this->assertSame('sibling', (new MultiSibling())->who());

        $this->assertSame('A-o', (new MultiA())->who());
        $this->assertSame('B-o', (new MultiB())->who());
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testSameFileOriginalAndOverride(): void
    {
        $this->initWith([SameOriginal::class => SameOverride::class]);

        $object = new SameOriginal();

        $this->assertInstanceOf(SameOverride::class, $object);
        $this->assertSame('override:orig', $object->tag());
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testLoadingOverrideWhenOriginalDeclaredThrows(): void
    {
        $this->initWith([BasicClass::class => BasicOverride::class]);

        require_once __DIR__ . '/Fixtures/Original/BasicClass.php';
        $this->assertTrue(class_exists(BasicClass::class, false));

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage(BasicClass::class);

        new BasicOverride();
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testMissingSourceThrows(): void
    {
        $this->initWith([
            'Vendor\\NoSuch\\Original' => 'Vendor\\NoSuch\\Override',
        ]);

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('Vendor\\NoSuch\\Original');

        new \Vendor\NoSuch\Original();
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testWrongParentThrows(): void
    {
        $this->initWith([SecondClass::class => WrongParentOverride::class]);

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage(SecondClass::class);

        new SecondClass();
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testTwoComposerClassLoaders(): void
    {
        $second = new \Composer\Autoload\ClassLoader();
        $second->addPsr4('SecondVendor\\Extra\\', __DIR__ . '/FixturesSecond/');
        spl_autoload_register([$second, 'loadClass'], true, false);

        $this->initWith([
            'SecondVendor\\Extra\\ExtraClass' => ExtraOverride::class,
        ]);

        $object = new \SecondVendor\Extra\ExtraClass();

        $this->assertInstanceOf(ExtraOverride::class, $object);
        $this->assertSame('extra-override', $object->extra());
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testReplaceProtectedToPublicMakesMethodCallable(): void
    {
        $this->initWith(
            [ReplaceableClass::class => ReplaceableOverride::class],
            [ReplaceableClass::class => ['visibilityProbe' => ['visibility' => 'public']]]
        );

        $object = new ReplaceableClass();

        $this->assertSame('orig', $object->visibilityProbe());
        $this->assertSame('orig', $object->callProbe());
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testReplacePrivateToPublicAllowsOverriding(): void
    {
        $this->initWith(
            [PrivateClass::class => PrivateOverride::class],
            [PrivateClass::class => ['hidden' => ['visibility' => 'public']]]
        );

        $this->assertSame('override-hidden', (new PrivateClass())->reveal());
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testReplaceMissingMethodThrows(): void
    {
        $this->initWith(
            [BasicClass::class => BasicOverride::class],
            [BasicClass::class => ['noSuchMethod' => ['visibility' => 'public']]]
        );

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('noSuchMethod');

        new BasicClass();
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testReplaceFinalMethodThrows(): void
    {
        $this->initWith(
            [FinalMethodClass::class => FinalMethodOverride::class],
            [FinalMethodClass::class => ['locked' => ['visibility' => 'protected']]]
        );

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('final');

        new FinalMethodClass();
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testWithoutComposerClassLoaderThrows(): void
    {
        class_exists(OverrideException::class, true);

        $this->initWith([BasicClass::class => BasicOverride::class]);

        $saved = [];
        foreach (spl_autoload_functions() as $function) {
            if (
                is_array($function)
                && isset($function[0], $function[1])
                && $function[0] instanceof \Composer\Autoload\ClassLoader
            ) {
                $saved[] = $function;
                spl_autoload_unregister($function);
            }
        }

        try {
            $this->expectException(OverrideException::class);
            $this->expectExceptionMessage('Composer ClassLoader');

            new BasicClass();
        } finally {
            foreach ($saved as $function) {
                spl_autoload_register($function, true, false);
            }
        }
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testSubclassInSameFileFailsWithClearError(): void
    {
        $this->initWith([SiblingBase::class => SiblingBaseOverride::class]);

        try {
            new SiblingBase();
            $this->fail('Expected OverrideException was not thrown.');
        } catch (OverrideException $e) {
            $this->assertStringContainsString('SiblingChild', $e->getMessage());
            $this->assertStringContainsString('separate file', $e->getMessage());
        }

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('separate file');

        new SiblingBase();
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testHelperInOverrideFileLoadedBeforeOriginal(): void
    {
        $this->initWith([HostClass::class => HostOverride::class]);

        $this->assertTrue(class_exists(HostHelper::class, true));
        $this->assertSame('helper', (new HostHelper())->helperTag());

        $object = new HostClass();

        $this->assertInstanceOf(HostOverride::class, $object);
        $this->assertSame('host', $object->tag());
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testFailedGeneratedIncludeFailsClearlyOnRetry(): void
    {
        $this->initWith([Throwing::class => ThrowingOverride::class]);

        try {
            new Throwing();
            $this->fail('Expected OverrideException was not thrown.');
        } catch (OverrideException $e) {
            $this->assertStringContainsString('failed to load', $e->getMessage());
        }

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('failed to load');

        new Throwing();
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testTwoOverridesInOneFileLoadViaDependency(): void
    {
        $this->initWith([
            MultiA::class => \Aclips\ClassOverride\Tests\Fixtures\Override\CombinedAOverride::class,
            MultiB::class => \Aclips\ClassOverride\Tests\Fixtures\Override\CombinedBOverride::class,
        ]);

        $this->assertSame('A-c', (new MultiA())->who());
        $this->assertSame('B-c', (new MultiB())->who());
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testConfiguredDependencyLoadsRecursively(): void
    {
        $this->initWith([
            BaseClass::class => BaseOverride::class,
            BasicClass::class => BasicOverride::class,
        ]);

        $object = new BasicClass();

        $this->assertSame('override:orig-hello', $object->hello());
        $this->assertSame(1042, $object->baseValue());
    }

    private function generatedCacheDirectory(): string
    {
        return FileCache::defaultDirectory();
    }

    /** @return list<string> */
    private function generatedCacheFiles(): array
    {
        $files = glob($this->generatedCacheDirectory() . '/*.php');

        if ($files === false) {
            return [];
        }

        sort($files);

        return $files;
    }

    private function clearGeneratedCache(): void
    {
        foreach (glob($this->generatedCacheDirectory() . '/*.php') ?: [] as $file) {
            unlink($file);
        }

        foreach (glob($this->generatedCacheDirectory() . '/*.tmp') ?: [] as $file) {
            unlink($file);
        }
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testGeneratedCacheIsWrittenOnFirstUse(): void
    {
        $this->clearGeneratedCache();

        $before = $this->generatedCacheFiles();

        $this->initWith([BasicClass::class => BasicOverride::class]);
        new BasicClass();

        $this->assertCount(2, array_diff($this->generatedCacheFiles(), $before));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testGeneratedCacheIsReusedOnSecondUse(): void
    {
        $before = $this->generatedCacheFiles();

        $this->initWith([BasicClass::class => BasicOverride::class]);
        new BasicClass();

        $this->assertSame([], array_diff($this->generatedCacheFiles(), $before));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testSourceChangeProducesNewCacheEntry(): void
    {
        $this->clearGeneratedCache();
        $this->writeInvalidationFixture('one');

        $before = $this->generatedCacheFiles();

        $this->initWith(['Invalidation\\Inv' => 'Invalidation\\InvOverride']);
        $this->assertSame('o:one', (new \Invalidation\Inv())->value());

        $this->assertCount(2, array_diff($this->generatedCacheFiles(), $before));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testChangedSourceIsCompiledAgain(): void
    {
        $this->writeInvalidationFixture('two');

        $before = $this->generatedCacheFiles();

        $this->initWith(['Invalidation\\Inv' => 'Invalidation\\InvOverride']);
        $this->assertSame('o:two', (new \Invalidation\Inv())->value());

        $this->assertCount(1, array_diff($this->generatedCacheFiles(), $before));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testConfigChangeProducesNewCacheEntry(): void
    {
        $this->clearGeneratedCache();
        $this->writeConfigInvalidationFixture();

        $before = $this->generatedCacheFiles();

        $this->initWith(['ConfigChange\\Cfg' => 'ConfigChange\\CfgOverride']);
        $this->assertSame('v', (new \ConfigChange\Cfg())->value());

        $this->assertCount(2, array_diff($this->generatedCacheFiles(), $before));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testChangedReplaceConfigIsCompiledAgain(): void
    {
        $this->writeConfigInvalidationFixture();

        $before = $this->generatedCacheFiles();

        $this->initWith(
            ['ConfigChange\\Cfg' => 'ConfigChange\\CfgOverride'],
            ['ConfigChange\\Cfg' => ['value' => ['visibility' => 'public']]]
        );
        $this->assertSame('v', (new \ConfigChange\Cfg())->value());

        $this->assertCount(1, array_diff($this->generatedCacheFiles(), $before));
    }

    private function writeInvalidationFixture(string $value): void
    {
        $directory = sys_get_temp_dir() . '/class-override-invalidation-src';

        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        file_put_contents(
            $directory . '/Inv.php',
            '<?php namespace Invalidation; class Inv { public function value(): string { return "'
            . $value
            . '"; } }'
        );
        file_put_contents(
            $directory . '/InvOverride.php',
            '<?php namespace Invalidation; class InvOverride extends \\Invalidation\\Inv'
            . ' { public function value(): string { return "o:" . parent::value(); } }'
        );

        $loader = new \Composer\Autoload\ClassLoader();
        $loader->addPsr4('Invalidation\\', $directory);
        spl_autoload_register([$loader, 'loadClass'], true, false);
    }

    private function writeConfigInvalidationFixture(): void
    {
        $directory = sys_get_temp_dir() . '/class-override-config-invalidation';

        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        file_put_contents(
            $directory . '/Cfg.php',
            '<?php namespace ConfigChange; class Cfg { public function value(): string { return "v"; } }'
        );
        file_put_contents(
            $directory . '/CfgOverride.php',
            '<?php namespace ConfigChange; class CfgOverride extends \\ConfigChange\\Cfg {}'
        );

        $loader = new \Composer\Autoload\ClassLoader();
        $loader->addPsr4('ConfigChange\\', $directory);
        spl_autoload_register([$loader, 'loadClass'], true, false);
    }
}
