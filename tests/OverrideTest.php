<?php

namespace Aclips\ClassOverride\Tests;

use Aclips\ClassOverride\Exception\OverrideException;
use Aclips\ClassOverride\Loader;
use Aclips\ClassOverride\Override;
use Aclips\ClassOverride\Tests\Fixtures\Original\BasicClass;
use Aclips\ClassOverride\Tests\Fixtures\Override\BasicOverride;
use PHPUnit\Framework\TestCase;

final class OverrideTest extends TestCase
{
    private string $configPath = '';

    protected function tearDown(): void
    {
        if (is_file($this->configPath)) {
            chmod($this->configPath, 0644);
            unlink($this->configPath);
        }
    }

    private function writeConfig(array $config): string
    {
        $this->configPath = sys_get_temp_dir() . '/class-override-config-' . uniqid('', true) . '.php';
        file_put_contents($this->configPath, '<?php return ' . var_export($config, true) . ';');

        return $this->configPath;
    }

    private function originalPath(): string
    {
        return __DIR__ . '/Fixtures/Original/BasicClass.php';
    }

    private function overridePath(): string
    {
        return __DIR__ . '/Fixtures/Override/BasicOverride.php';
    }

    private function validEntry(array $overrides = []): array
    {
        return array_merge(
            [
                'original_class_path' => $this->originalPath(),
                'override_class_path' => $this->overridePath(),
            ],
            $overrides
        );
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitFailsWhenConfigFileMissing(): void
    {
        $path = sys_get_temp_dir() . '/class-override-missing-' . uniqid('', true) . '.php';

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage($path);

        Override::init($path);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitFailsWhenConfigFileUnreadable(): void
    {
        $this->writeConfig([]);
        chmod($this->configPath, 0000);
        if (is_readable($this->configPath)) {
            $this->markTestSkipped('File permissions are not enforced for the current user.');
        }

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage($this->configPath);

        Override::init($this->configPath);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitFailsWhenConfigDoesNotReturnArray(): void
    {
        $path = sys_get_temp_dir() . '/class-override-config-' . uniqid('', true) . '.php';
        $this->configPath = $path;
        file_put_contents($path, '<?php return "not-an-array";');

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('must return an array');

        Override::init($path);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitWrapsExceptionThrownByConfigFile(): void
    {
        $path = sys_get_temp_dir() . '/class-override-config-' . uniqid('', true) . '.php';
        $this->configPath = $path;
        file_put_contents($path, '<?php throw new \RuntimeException("boom");');

        try {
            Override::init($path);
            $this->fail('Expected OverrideException was not thrown.');
        } catch (OverrideException $e) {
            $this->assertInstanceOf(\RuntimeException::class, $e->getPrevious());
            $this->assertSame('boom', $e->getPrevious()->getMessage());
        }
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitFailsWhenEntryIsNotArray(): void
    {
        $path = $this->writeConfig(['Vendor\\Package\\Target' => 'some/file.php']);

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('must be an array');

        Override::init($path);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitFailsWhenEntryKeyIsNotClassName(): void
    {
        $path = $this->writeConfig(['not a class' => $this->validEntry()]);

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('fully qualified class name');

        Override::init($path);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitFailsWhenEntryKeyIsNumeric(): void
    {
        $path = $this->writeConfig([0 => $this->validEntry()]);

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('fully qualified class name');

        Override::init($path);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitFailsWhenOriginalClassPathMissing(): void
    {
        $path = $this->writeConfig([
            BasicClass::class => ['override_class_path' => $this->overridePath()],
        ]);

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage("'original_class_path'");

        Override::init($path);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitFailsWhenOverrideClassPathMissing(): void
    {
        $path = $this->writeConfig([
            BasicClass::class => ['original_class_path' => $this->originalPath()],
        ]);

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage("'override_class_path'");

        Override::init($path);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitFailsWhenOriginalClassPathNotString(): void
    {
        $path = $this->writeConfig([
            BasicClass::class => $this->validEntry(['original_class_path' => 42]),
        ]);

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('original_class_path');

        Override::init($path);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitFailsWhenOriginalClassPathDoesNotExist(): void
    {
        $missing = sys_get_temp_dir() . '/class-override-missing-source-' . uniqid('', true) . '.php';
        $path = $this->writeConfig([
            BasicClass::class => $this->validEntry(['original_class_path' => $missing]),
        ]);

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage($missing);

        Override::init($path);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitFailsWhenOverrideClassPathDoesNotExist(): void
    {
        $missing = sys_get_temp_dir() . '/class-override-missing-override-' . uniqid('', true) . '.php';
        $path = $this->writeConfig([
            BasicClass::class => $this->validEntry(['override_class_path' => $missing]),
        ]);

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage($missing);

        Override::init($path);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitFailsWhenOriginalClassNotFoundInFile(): void
    {
        $path = $this->writeConfig([
            'Vendor\\Package\\Missing' => $this->validEntry(),
        ]);

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('Vendor\\Package\\Missing');

        Override::init($path);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitFailsWhenOverrideFileHasNoExtendingClass(): void
    {
        $path = $this->writeConfig([
            'Aclips\\ClassOverride\\Tests\\Fixtures\\Original\\SecondClass' => [
                'original_class_path' => __DIR__ . '/Fixtures/Original/SecondClass.php',
                'override_class_path' => __DIR__ . '/Fixtures/Override/WrongParentOverride.php',
            ],
        ]);

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('No class extending');

        Override::init($path);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitFailsOnUnknownEntryKey(): void
    {
        $path = $this->writeConfig([
            BasicClass::class => $this->validEntry(['extra' => 1]),
        ]);

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage("Unknown key 'extra'");

        Override::init($path);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitFailsOnInvalidMethodNameInReplace(): void
    {
        $path = $this->writeConfig([
            BasicClass::class => $this->validEntry([
                'replace' => ['bad method' => ['visibility' => 'public']],
            ]),
        ]);

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('method name');

        Override::init($path);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitFailsWhenReplaceEntryIsNotArray(): void
    {
        $path = $this->writeConfig([
            BasicClass::class => $this->validEntry([
                'replace' => ['someMethod' => 'public'],
            ]),
        ]);

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('must be an array');

        Override::init($path);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitFailsOnUnknownReplaceKey(): void
    {
        $path = $this->writeConfig([
            BasicClass::class => $this->validEntry([
                'replace' => ['someMethod' => ['visibility' => 'public', 'extra' => 1]],
            ]),
        ]);

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage("Unknown key 'extra'");

        Override::init($path);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitFailsOnInvalidVisibility(): void
    {
        $path = $this->writeConfig([
            BasicClass::class => $this->validEntry([
                'replace' => ['someMethod' => ['visibility' => 'internal']],
            ]),
        ]);

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('visibility');

        Override::init($path);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitFailsWhenVisibilityMissing(): void
    {
        $path = $this->writeConfig([
            BasicClass::class => $this->validEntry([
                'replace' => ['someMethod' => []],
            ]),
        ]);

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage("'visibility'");

        Override::init($path);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitRegistersLoaderAtFrontOfAutoloadQueue(): void
    {
        $path = $this->writeConfig([BasicClass::class => $this->validEntry()]);

        Override::init($path);

        $functions = spl_autoload_functions();
        $this->assertNotEmpty($functions);
        $this->assertInstanceOf(Loader::class, $functions[0][0]);
        $this->assertSame('load', $functions[0][1]);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitDoesNotDeclareTargetClasses(): void
    {
        $path = $this->writeConfig([BasicClass::class => $this->validEntry()]);

        Override::init($path);

        $this->assertFalse(class_exists(BasicClass::class, false));
        $this->assertFalse(class_exists(BasicOverride::class, false));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitTwiceWithSameConfigIsIdempotent(): void
    {
        $path = $this->writeConfig([BasicClass::class => $this->validEntry()]);

        Override::init($path);
        $count = count(spl_autoload_functions());
        Override::init($path);

        $this->assertSame($count, count(spl_autoload_functions()));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitTwiceWithSameConfigAfterLoadIsIdempotent(): void
    {
        $path = $this->writeConfig([BasicClass::class => $this->validEntry()]);

        Override::init($path);
        new BasicClass();
        Override::init($path);

        $this->assertTrue(class_exists(BasicClass::class, false));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitTwiceWithDifferentConfigThrows(): void
    {
        $path1 = $this->writeConfig([BasicClass::class => $this->validEntry()]);
        Override::init($path1);

        $path2 = sys_get_temp_dir() . '/class-override-config-' . uniqid('', true) . '.php';
        file_put_contents($path2, '<?php return ' . var_export(
            [
                'Aclips\\ClassOverride\\Tests\\Fixtures\\Original\\SecondClass' => [
                    'original_class_path' => __DIR__ . '/Fixtures/Original/SecondClass.php',
                    'override_class_path' => __DIR__ . '/Fixtures/Override/SecondOverride.php',
                ],
            ],
            true
        ) . ';');

        try {
            Override::init($path2);
            $this->fail('Expected OverrideException was not thrown.');
        } catch (OverrideException $e) {
            unlink($path2);
            $this->assertStringContainsString('different configuration', $e->getMessage());
        }
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitFailsWhenOriginalAlreadyDeclared(): void
    {
        require_once __DIR__ . '/Fixtures/Original/BasicClass.php';
        $this->assertTrue(class_exists(BasicClass::class, false));

        $path = $this->writeConfig([BasicClass::class => $this->validEntry()]);

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('already declared');

        Override::init($path);
    }
}
