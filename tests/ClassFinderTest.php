<?php

namespace Aclips\ClassOverride\Tests;

use Aclips\ClassOverride\Compiler\ClassFinder;
use Aclips\ClassOverride\Exception\OverrideException;
use PHPUnit\Framework\TestCase;

final class ClassFinderTest extends TestCase
{
    private ClassFinder $finder;

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        $this->finder = new ClassFinder();
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    private function file(string $code): string
    {
        $path = sys_get_temp_dir() . '/class-finder-' . uniqid('', true) . '.php';
        file_put_contents($path, $code);
        $this->files[] = $path;

        return $path;
    }

    public function testFindsClassInNamespacedFile(): void
    {
        $path = $this->file('<?php namespace Vendor\Package; class SomeClass {}');

        $match = $this->finder->find($path, 'Vendor\\Package\\SomeClass');

        $this->assertSame('SomeClass', $match->class->name->toString());
        $this->assertNotEmpty($match->stmts);
    }

    public function testFindsTargetAmongSeveralClassesInOneFile(): void
    {
        $path = $this->file(
            '<?php namespace Vendor\Package; class First {} class Second {} class Third {}'
        );

        $match = $this->finder->find($path, 'Vendor\\Package\\Second');

        $this->assertSame('Second', $match->class->name->toString());
    }

    public function testFindsClassWithoutNamespace(): void
    {
        $path = $this->file('<?php class GlobalTarget {}');

        $match = $this->finder->find($path, 'GlobalTarget');

        $this->assertSame('GlobalTarget', $match->class->name->toString());
    }

    public function testFindsClassDeclaredInsideConditional(): void
    {
        $path = $this->file(
            '<?php namespace Vendor\Package; if (!class_exists(Cond::class)) { class Cond {} }'
        );

        $match = $this->finder->find($path, 'Vendor\\Package\\Cond');

        $this->assertSame('Cond', $match->class->name->toString());
    }

    public function testIgnoresAnonymousClasses(): void
    {
        $path = $this->file(
            '<?php namespace Vendor\Package; $object = new class {}; class Named {}'
        );

        $match = $this->finder->find($path, 'Vendor\\Package\\Named');

        $this->assertSame('Named', $match->class->name->toString());
    }

    public function testDoesNotMatchInterfaceWithSameName(): void
    {
        $path = $this->file('<?php namespace Vendor\Package; interface SomeClass {}');

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('not found');

        $this->finder->find($path, 'Vendor\\Package\\SomeClass');
    }

    public function testDoesNotMatchTraitWithSameName(): void
    {
        $path = $this->file('<?php namespace Vendor\Package; trait SomeClass {}');

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('not found');

        $this->finder->find($path, 'Vendor\\Package\\SomeClass');
    }

    public function testDoesNotMatchEnumWithSameName(): void
    {
        $path = $this->file('<?php namespace Vendor\Package; enum SomeClass { case A; }');

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('not found');

        $this->finder->find($path, 'Vendor\\Package\\SomeClass');
    }

    public function testFailsWhenClassNotFound(): void
    {
        $path = $this->file('<?php namespace Vendor\Package; class Other {}');

        try {
            $this->finder->find($path, 'Vendor\\Package\\Missing');
            $this->fail('Expected OverrideException was not thrown.');
        } catch (OverrideException $e) {
            $this->assertStringContainsString('Vendor\\Package\\Missing', $e->getMessage());
            $this->assertStringContainsString($path, $e->getMessage());
        }
    }

    public function testFailsWhenDeclarationIsAmbiguous(): void
    {
        $path = $this->file(
            '<?php namespace Vendor\Package; if ($flag) { class Dup {} } else { class Dup {} }'
        );

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('more than once');

        $this->finder->find($path, 'Vendor\\Package\\Dup');
    }

    public function testFailsOnInvalidPhpFile(): void
    {
        $path = $this->file('<?php namespace Vendor\Package; class {');

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage($path);

        $this->finder->find($path, 'Vendor\\Package\\Broken');
    }

    public function testFailsWhenFileMissing(): void
    {
        $path = sys_get_temp_dir() . '/class-finder-missing-' . uniqid('', true) . '.php';

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage($path);

        $this->finder->find($path, 'Vendor\\Package\\SomeClass');
    }
}
