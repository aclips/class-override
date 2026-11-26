<?php

namespace Aclips\ClassOverride\Tests;

use Aclips\ClassOverride\Compiler\MethodModifier;
use Aclips\ClassOverride\Exception\OverrideException;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\ParserFactory;
use PHPUnit\Framework\TestCase;

final class MethodModifierTest extends TestCase
{
    private MethodModifier $modifier;

    protected function setUp(): void
    {
        $this->modifier = new MethodModifier();
    }

    private function parseClass(string $code): Class_
    {
        $stmts = (new ParserFactory())->createForNewestSupportedVersion()->parse($code);

        foreach ($stmts as $stmt) {
            if ($stmt instanceof Class_) {
                return $stmt;
            }
        }

        throw new \RuntimeException('No class declaration in test snippet.');
    }

    private function method(Class_ $class, string $name): ClassMethod
    {
        foreach ($class->getMethods() as $method) {
            if ($method->name->toString() === $name) {
                return $method;
            }
        }

        throw new \RuntimeException(sprintf('Method "%s" not found in parsed class.', $name));
    }

    public function testChangesProtectedToPublic(): void
    {
        $class = $this->parseClass('<?php class Target { protected function probe() {} }');

        $this->modifier->apply($class, ['probe' => ['visibility' => 'public']], 'Target');

        $method = $this->method($class, 'probe');
        $this->assertTrue($method->isPublic());
        $this->assertFalse($method->isProtected());
    }

    public function testChangesPublicToProtected(): void
    {
        $class = $this->parseClass('<?php class Target { public function probe() {} }');

        $this->modifier->apply($class, ['probe' => ['visibility' => 'protected']], 'Target');

        $this->assertTrue($this->method($class, 'probe')->isProtected());
    }

    public function testChangesPublicToPrivate(): void
    {
        $class = $this->parseClass('<?php class Target { public function probe() {} }');

        $this->modifier->apply($class, ['probe' => ['visibility' => 'private']], 'Target');

        $this->assertTrue($this->method($class, 'probe')->isPrivate());
    }

    public function testMethodNameMatchIsCaseInsensitive(): void
    {
        $class = $this->parseClass('<?php class Target { protected function myMethod() {} }');

        $this->modifier->apply($class, ['MYMETHOD' => ['visibility' => 'public']], 'Target');

        $this->assertTrue($this->method($class, 'myMethod')->isPublic());
    }

    public function testChangesPrivateToPublic(): void
    {
        $class = $this->parseClass('<?php class Target { private function probe() {} }');

        $this->modifier->apply($class, ['probe' => ['visibility' => 'public']], 'Target');

        $this->assertTrue($this->method($class, 'probe')->isPublic());
    }

    public function testPreservesStaticAndFinalIndependentModifiers(): void
    {
        $class = $this->parseClass(
            '<?php class Target { protected static function probe() {} public function other() {} }'
        );

        $this->modifier->apply(
            $class,
            ['probe' => ['visibility' => 'public'], 'other' => ['visibility' => 'private']],
            'Target'
        );

        $probe = $this->method($class, 'probe');
        $this->assertTrue($probe->isPublic());
        $this->assertTrue($probe->isStatic());

        $other = $this->method($class, 'other');
        $this->assertTrue($other->isPrivate());
        $this->assertFalse($other->isStatic());
    }

    public function testChangesAbstractMethodVisibility(): void
    {
        $class = $this->parseClass('<?php abstract class Target { abstract protected function probe(); }');

        $this->modifier->apply($class, ['probe' => ['visibility' => 'public']], 'Target');

        $method = $this->method($class, 'probe');
        $this->assertTrue($method->isPublic());
        $this->assertTrue($method->isAbstract());
    }

    public function testChangesConstructorVisibility(): void
    {
        $class = $this->parseClass('<?php class Target { public function __construct() {} }');

        $this->modifier->apply($class, ['__construct' => ['visibility' => 'protected']], 'Target');

        $this->assertTrue($this->method($class, '__construct')->isProtected());
    }

    public function testSameVisibilityIsAccepted(): void
    {
        $class = $this->parseClass('<?php class Target { public function probe() {} }');

        $this->modifier->apply($class, ['probe' => ['visibility' => 'public']], 'Target');

        $this->assertTrue($this->method($class, 'probe')->isPublic());
    }

    public function testMissingMethodThrows(): void
    {
        $class = $this->parseClass('<?php class Target { public function probe() {} }');

        try {
            $this->modifier->apply($class, ['noSuchMethod' => ['visibility' => 'public']], 'Target');
            $this->fail('Expected OverrideException was not thrown.');
        } catch (OverrideException $e) {
            $this->assertStringContainsString('noSuchMethod', $e->getMessage());
            $this->assertStringContainsString('Target', $e->getMessage());
            $this->assertStringContainsString('traits', $e->getMessage());
        }
    }

    public function testFinalMethodThrows(): void
    {
        $class = $this->parseClass('<?php class Target { final public function probe() {} }');

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('final');

        $this->modifier->apply($class, ['probe' => ['visibility' => 'protected']], 'Target');
    }

    public function testInvalidVisibilityThrows(): void
    {
        $class = $this->parseClass('<?php class Target { public function probe() {} }');

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('visibility');

        $this->modifier->apply($class, ['probe' => ['visibility' => 'internal']], 'Target');
    }

    public function testMissingVisibilityKeyThrows(): void
    {
        $class = $this->parseClass('<?php class Target { public function probe() {} }');

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage("'visibility'");

        $this->modifier->apply($class, ['probe' => []], 'Target');
    }

    public function testUnknownSettingsKeyThrows(): void
    {
        $class = $this->parseClass('<?php class Target { public function probe() {} }');

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage("Unknown key 'body'");

        $this->modifier->apply(
            $class,
            ['probe' => ['visibility' => 'public', 'body' => 'return 1;']],
            'Target'
        );
    }

    public function testSettingsNotArrayThrows(): void
    {
        $class = $this->parseClass('<?php class Target { public function probe() {} }');

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('must be an array');

        $this->modifier->apply($class, ['probe' => 'public'], 'Target');
    }
}
