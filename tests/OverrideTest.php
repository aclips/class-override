<?php

namespace Aclips\ClassOverride\Tests;

use Aclips\ClassOverride\Exception\OverrideException;
use Aclips\ClassOverride\Loader;
use Aclips\ClassOverride\Override;
use Aclips\ClassOverride\Tests\Fixtures\Override\WrongParentOverride;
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

    private function writeConfig(string $contents): string
    {
        $this->configPath = sys_get_temp_dir() . '/class-override-config-' . uniqid('', true) . '.php';
        file_put_contents($this->configPath, $contents);

        return $this->configPath;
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
        $path = $this->writeConfig('<?php return [];');
        chmod($path, 0000);
        if (is_readable($path)) {
            $this->markTestSkipped('File permissions are not enforced for the current user.');
        }

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage($path);

        Override::init($path);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitFailsWhenConfigDoesNotReturnArray(): void
    {
        $path = $this->writeConfig('<?php return "not-an-array";');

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
        $path = $this->writeConfig('<?php throw new \RuntimeException("boom");');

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
        $path = $this->writeConfig('<?php return ["Vendor\\Package\\Target" => "App\\Override\\Target"];');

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
        $path = $this->writeConfig('<?php return ["not a class" => ["class" => "App\\Override\\Target"]];');

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('fully qualified class name');

        Override::init($path);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitFailsWhenClassKeyMissing(): void
    {
        $path = $this->writeConfig('<?php return ["Vendor\\Package\\Target" => []];');

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage("'class'");

        Override::init($path);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitFailsWhenClassNameInvalid(): void
    {
        $path = $this->writeConfig('<?php return ["Vendor\\Package\\Target" => ["class" => "Bad Class"]];');

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('Invalid class name');

        Override::init($path);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitFailsOnUnknownEntryKey(): void
    {
        $path = $this->writeConfig(
            '<?php return ["Vendor\\Package\\Target" => ["class" => "App\\Override\\Target", "extra" => 1]];'
        );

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
        $path = $this->writeConfig(
            '<?php return ["Vendor\\Package\\Target" => ["class" => "App\\Override\\Target",'
            . ' "replace" => ["bad method" => ["visibility" => "public"]]]];'
        );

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
        $path = $this->writeConfig(
            '<?php return ["Vendor\\Package\\Target" => ["class" => "App\\Override\\Target",'
            . ' "replace" => ["someMethod" => "public"]]];'
        );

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
        $path = $this->writeConfig(
            '<?php return ["Vendor\\Package\\Target" => ["class" => "App\\Override\\Target",'
            . ' "replace" => ["someMethod" => ["visibility" => "public", "extra" => 1]]]];'
        );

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
        $path = $this->writeConfig(
            '<?php return ["Vendor\\Package\\Target" => ["class" => "App\\Override\\Target",'
            . ' "replace" => ["someMethod" => ["visibility" => "internal"]]]];'
        );

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('visibility');

        Override::init($path);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitFailsWhenEntryKeyIsNumeric(): void
    {
        $path = $this->writeConfig('<?php return [0 => ["class" => "App\\Override\\Target"]];');

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('fully qualified class name');

        Override::init($path);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitFailsWhenVisibilityMissing(): void
    {
        $path = $this->writeConfig(
            '<?php return ["Vendor\\Package\\Target" => ["class" => "App\\Override\\Target",'
            . ' "replace" => ["someMethod" => []]]];'
        );

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage("'visibility'");

        Override::init($path);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitFailsWhenOriginalAlreadyDeclared(): void
    {
        require_once __DIR__ . '/Fixtures/Original/BasicClass.php';
        $this->assertTrue(class_exists(\Aclips\ClassOverride\Tests\Fixtures\Original\BasicClass::class, false));

        $path = $this->writeConfig(
            '<?php return ["Aclips\\ClassOverride\\Tests\\Fixtures\\Original\\BasicClass"'
            . ' => ["class" => "Aclips\\ClassOverride\\Tests\\Fixtures\\Override\\BasicOverride"]];'
        );

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('already declared');

        Override::init($path);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitFailsWhenOverrideAlreadyDeclared(): void
    {
        require_once __DIR__ . '/Fixtures/Override/WrongParentOverride.php';
        $this->assertTrue(class_exists(WrongParentOverride::class, false));

        $path = $this->writeConfig(
            '<?php return ["Aclips\\ClassOverride\\Tests\\Fixtures\\Original\\SecondClass"'
            . ' => ["class" => "Aclips\\ClassOverride\\Tests\\Fixtures\\Override\\WrongParentOverride"]];'
        );

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('WrongParentOverride');

        Override::init($path);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitTwiceWithSameConfigAfterLoadIsIdempotent(): void
    {
        $path = $this->writeConfig(
            '<?php return ["Aclips\\ClassOverride\\Tests\\Fixtures\\Original\\BasicClass"'
            . ' => ["class" => "Aclips\\ClassOverride\\Tests\\Fixtures\\Override\\BasicOverride"]];'
        );

        Override::init($path);
        new \Aclips\ClassOverride\Tests\Fixtures\Original\BasicClass();
        Override::init($path);

        $this->assertTrue(
            class_exists(\Aclips\ClassOverride\Tests\Fixtures\Original\BasicClass::class, false)
        );
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitRegistersLoaderAtFrontOfAutoloadQueue(): void
    {
        $path = $this->writeConfig(
            '<?php return ["Vendor\\Package\\Target" => ["class" => "App\\Override\\Target"]];'
        );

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
        $path = $this->writeConfig(
            '<?php return ["Vendor\\Package\\Target" => ["class" => "App\\Override\\Target"]];'
        );

        Override::init($path);

        $this->assertFalse(class_exists('Vendor\\Package\\Target', false));
        $this->assertFalse(class_exists('App\\Override\\Target', false));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitTwiceWithSameConfigIsIdempotent(): void
    {
        $path = $this->writeConfig(
            '<?php return ["Vendor\\Package\\Target" => ["class" => "App\\Override\\Target"]];'
        );

        Override::init($path);
        $count = count(spl_autoload_functions());
        Override::init($path);

        $this->assertSame($count, count(spl_autoload_functions()));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testInitTwiceWithDifferentConfigThrows(): void
    {
        $path1 = $this->writeConfig(
            '<?php return ["Vendor\\Package\\Target" => ["class" => "App\\Override\\Target"]];'
        );
        Override::init($path1);

        $path2 = sys_get_temp_dir() . '/class-override-config-' . uniqid('', true) . '.php';
        file_put_contents(
            $path2,
            '<?php return ["Vendor\\Package\\Other" => ["class" => "App\\Override\\Other"]];'
        );

        try {
            Override::init($path2);
            $this->fail('Expected OverrideException was not thrown.');
        } catch (OverrideException $e) {
            unlink($path2);
            $this->assertStringContainsString('different configuration', $e->getMessage());
        }
    }
}
