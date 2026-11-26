<?php

namespace Aclips\ClassOverride\Tests;

use Aclips\ClassOverride\Compiler\ClassCompiler;
use Aclips\ClassOverride\Compiler\ClassFinder;
use Aclips\ClassOverride\Exception\OverrideException;
use PHPUnit\Framework\TestCase;

final class ClassCompilerTest extends TestCase
{
    private ClassCompiler $compiler;

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        $this->compiler = new ClassCompiler(new ClassFinder());
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    private function namespace(): string
    {
        return 'CtNs' . bin2hex(random_bytes(5));
    }

    private function file(string $code): string
    {
        $path = sys_get_temp_dir() . '/class-compiler-' . uniqid('', true) . '.php';
        file_put_contents($path, $code);
        $this->files[] = $path;

        return $path;
    }

    private function includeGenerated(string $code): string
    {
        $path = sys_get_temp_dir() . '/class-compiler-generated-' . uniqid('', true) . '.php';
        file_put_contents($path, $code);
        $this->files[] = $path;
        require $path;

        return $path;
    }

    public function testGeneratesDeclarationUnderVirtualName(): void
    {
        $ns = $this->namespace();
        $path = $this->file(
            "<?php namespace $ns; class Target { public function hello(): string { return 'orig'; } }"
        );
        $fqcn = $ns . '\\Target';

        $code = $this->compiler->compileOriginal($path, [$fqcn]);
        $this->includeGenerated($code);

        $virtual = ClassCompiler::virtualFqcn($fqcn);

        $this->assertTrue(class_exists($virtual, false));
        $this->assertFalse(class_exists($fqcn, false));

        $object = new $virtual();
        $this->assertSame('orig', $object->hello());
    }

    public function testVirtualNameIsDeterministic(): void
    {
        $ns = $this->namespace();
        $path = $this->file(
            "<?php namespace $ns; class Target { public function hello(): string { return 'orig'; } }"
        );
        $fqcn = $ns . '\\Target';

        $this->assertSame(
            ClassCompiler::virtualFqcn($fqcn),
            ClassCompiler::virtualFqcn($fqcn)
        );

        $first = $this->compiler->compileOriginal($path, [$fqcn]);
        $second = $this->compiler->compileOriginal($path, [$fqcn]);

        $this->assertSame($first, $second);

        $virtual = ClassCompiler::virtualFqcn($fqcn);
        $shortName = substr($virtual, strrpos($virtual, '\\') + 1);

        $this->assertStringContainsString('class ' . $shortName, $first);
    }

    public function testPreservesConstantsPropertiesAndMethods(): void
    {
        $ns = $this->namespace();
        $path = $this->file(
            "<?php namespace $ns; class Target {"
            . " public const KIND = 'k';"
            . " private string \$value = 'stored';"
            . " public function getValue(): string { return \$this->value; }"
            . "}"
        );
        $fqcn = $ns . '\\Target';

        $this->includeGenerated($this->compiler->compileOriginal($path, [$fqcn]));

        $virtual = ClassCompiler::virtualFqcn($fqcn);

        $this->assertSame('k', constant($virtual . '::KIND'));
        $this->assertSame('stored', (new $virtual())->getValue());
    }

    public function testPreservesTraits(): void
    {
        $ns = $this->namespace();
        $path = $this->file(
            "<?php namespace $ns; trait Greeting { public function greet(): string { return 'hi'; } }"
            . " class Target { use Greeting; }"
        );
        $fqcn = $ns . '\\Target';

        $this->includeGenerated($this->compiler->compileOriginal($path, [$fqcn]));

        $virtual = ClassCompiler::virtualFqcn($fqcn);

        $this->assertSame('hi', (new $virtual())->greet());
    }

    public function testPreservesImplements(): void
    {
        $ns = $this->namespace();
        $path = $this->file(
            "<?php namespace $ns; class Target implements \\Countable {"
            . " public function count(): int { return 3; }"
            . "}"
        );
        $fqcn = $ns . '\\Target';

        $this->includeGenerated($this->compiler->compileOriginal($path, [$fqcn]));

        $virtual = ClassCompiler::virtualFqcn($fqcn);
        $object = new $virtual();

        $this->assertInstanceOf(\Countable::class, $object);
        $this->assertSame(3, count($object));
    }

    public function testPreservesAttributes(): void
    {
        $ns = $this->namespace();
        $path = $this->file(
            "<?php namespace $ns; #[\\Attribute] class Marker {}"
            . " #[Marker] class Target { public function hello(): string { return 'x'; } }"
        );
        $fqcn = $ns . '\\Target';

        $this->includeGenerated($this->compiler->compileOriginal($path, [$fqcn]));

        $virtual = ClassCompiler::virtualFqcn($fqcn);
        $reflection = new \ReflectionClass($virtual);

        $this->assertCount(1, $reflection->getAttributes());
        $this->assertStringEndsWith('Marker', $reflection->getAttributes()[0]->getName());
    }

    public function testFinalClassThrows(): void
    {
        $ns = $this->namespace();
        $path = $this->file("<?php namespace $ns; final class Target {}");
        $fqcn = $ns . '\\Target';

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('final');

        $this->compiler->compileOriginal($path, [$fqcn]);
    }

    public function testRenamesOnlyConfiguredClassesInFile(): void
    {
        $ns = $this->namespace();
        $path = $this->file(
            "<?php namespace $ns; class First { public function a(): int { return 1; } }"
            . " class Second { public function b(): int { return 2; } }"
        );
        $first = $ns . '\\First';
        $second = $ns . '\\Second';

        $this->includeGenerated($this->compiler->compileOriginal($path, [$first]));

        $this->assertTrue(class_exists(ClassCompiler::virtualFqcn($first), false));
        $this->assertFalse(class_exists($first, false));
        $this->assertTrue(class_exists($second, false));
        $this->assertSame(2, (new $second())->b());
    }

    public function testRenamesAllConfiguredClassesInOneFile(): void
    {
        $ns = $this->namespace();
        $path = $this->file(
            "<?php namespace $ns; class First {} class Second {} class Untouched {}"
        );
        $first = $ns . '\\First';
        $second = $ns . '\\Second';

        $this->includeGenerated($this->compiler->compileOriginal($path, [$first, $second]));

        $this->assertTrue(class_exists(ClassCompiler::virtualFqcn($first), false));
        $this->assertTrue(class_exists(ClassCompiler::virtualFqcn($second), false));
        $this->assertFalse(class_exists($first, false));
        $this->assertFalse(class_exists($second, false));
        $this->assertTrue(class_exists($ns . '\\Untouched', false));
    }

    public function testThrowsWhenNoConfiguredClassInFile(): void
    {
        $ns = $this->namespace();
        $path = $this->file("<?php namespace $ns; class Other {}");

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage($ns . '\\Missing');

        $this->compiler->compileOriginal($path, [$ns . '\\Missing']);
    }

    public function testThrowsWhenParentIsFinal(): void
    {
        $ns = $this->namespace();
        $path = $this->file(
            "<?php namespace $ns; class Target extends"
            . " \\Aclips\\ClassOverride\\Tests\\Fixtures\\Original\\FinalParent {}"
        );
        $fqcn = $ns . '\\Target';

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('FinalParent');

        $this->compiler->compileOriginal($path, [$fqcn]);
    }

    public function testThrowsWhenParentIsMissing(): void
    {
        $ns = $this->namespace();
        $path = $this->file(
            "<?php namespace $ns; class Target extends \\Vendor\\Package\\NoSuchParent {}"
        );
        $fqcn = $ns . '\\Target';

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('NoSuchParent');

        $this->compiler->compileOriginal($path, [$fqcn]);
    }

    public function testCompileAppliesReplaceToMethods(): void
    {
        $ns = $this->namespace();
        $path = $this->file(
            "<?php namespace $ns; class Target { protected function probe(): string { return 'x'; } }"
        );
        $fqcn = $ns . '\\Target';

        $code = $this->compiler->compile(
            $path,
            [$fqcn],
            [],
            [$fqcn => ['probe' => ['visibility' => 'public']]]
        );
        $this->includeGenerated($code);

        $virtual = ClassCompiler::virtualFqcn($fqcn);
        $method = new \ReflectionMethod($virtual, 'probe');

        $this->assertTrue($method->isPublic());
        $this->assertSame('x', (new $virtual())->probe());
    }

    public function testCompileReplaceMissingMethodThrows(): void
    {
        $ns = $this->namespace();
        $path = $this->file(
            "<?php namespace $ns; class Target { public function probe(): string { return 'x'; } }"
        );
        $fqcn = $ns . '\\Target';

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('absent');

        $this->compiler->compile(
            $path,
            [$fqcn],
            [],
            [$fqcn => ['absent' => ['visibility' => 'public']]]
        );
    }

    public function testFileAndDirMagicConstantsPointToOriginalSource(): void
    {
        $ns = $this->namespace();
        $path = $this->file(
            "<?php namespace $ns; class Target {"
            . ' public function file(): string { return __FILE__; }'
            . ' public function dir(): string { return __DIR__; }'
            . ' public function method(): string { return __METHOD__; }'
            . '}'
        );
        $fqcn = $ns . '\\Target';

        $this->includeGenerated($this->compiler->compileOriginal($path, [$fqcn]));

        $virtual = ClassCompiler::virtualFqcn($fqcn);
        $object = new $virtual();

        $this->assertSame(realpath($path), $object->file());
        $this->assertSame(dirname(realpath($path)), $object->dir());
        $this->assertSame($virtual . '::method', $object->method());
    }

    public function testDiscoverChildClassFindsExtendingClass(): void
    {
        $ns = $this->namespace();
        $path = $this->file(
            "<?php namespace $ns; class Parent1 {} class Child1 extends Parent1 {} class Other1 {}"
        );

        $this->assertSame(
            $ns . '\\Child1',
            $this->compiler->discoverChildClass($path, $ns . '\\Parent1')
        );
    }

    public function testDiscoverChildClassFindsFullyQualifiedExtendingClass(): void
    {
        $ns = $this->namespace();
        $path = $this->file(
            "<?php namespace $ns; class Parent2 {} class Child2 extends \\$ns\\Parent2 {}"
        );

        $this->assertSame(
            $ns . '\\Child2',
            $this->compiler->discoverChildClass($path, $ns . '\\Parent2')
        );
    }

    public function testDiscoverChildClassFailsWhenNoExtendingClass(): void
    {
        $ns = $this->namespace();
        $path = $this->file("<?php namespace $ns; class Lonely {}");

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('No class extending');

        $this->compiler->discoverChildClass($path, $ns . '\\Parent');
    }

    public function testDiscoverChildClassFailsWhenAmbiguous(): void
    {
        $ns = $this->namespace();
        $path = $this->file(
            "<?php namespace $ns; class Parent3 {}"
            . ' if ($flag) { class ChildA extends Parent3 {} }'
            . ' else { class ChildB extends Parent3 {} }'
        );

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('More than one class extending');

        $this->compiler->discoverChildClass($path, $ns . '\\Parent3');
    }
}
