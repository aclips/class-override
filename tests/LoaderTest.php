<?php

namespace Aclips\ClassOverride\Tests;

use Aclips\ClassOverride\Exception\OverrideException;
use Aclips\ClassOverride\Loader;
use PHPUnit\Framework\TestCase;

final class LoaderTest extends TestCase
{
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
}
