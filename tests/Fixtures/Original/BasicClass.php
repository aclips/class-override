<?php

namespace Aclips\ClassOverride\Tests\Fixtures\Original;

class BasicClass extends BaseClass implements BasicContract
{
    use NameTrait;

    public const KIND = 'basic';

    private string $name;

    public function __construct(string $name = 'default')
    {
        $this->name = $name;
    }

    public function hello(): string
    {
        return 'orig-hello';
    }

    protected function secret(): string
    {
        return 'orig-secret';
    }

    public function callSecret(): string
    {
        return $this->secret();
    }

    public function name(): string
    {
        return $this->name;
    }

    public function selfName(): string
    {
        return self::class;
    }

    public function staticName(): string
    {
        return static::class;
    }

    public function magicClass(): string
    {
        return __CLASS__;
    }

    public function makeSelf(): self
    {
        return new self();
    }

    public static function make(): string
    {
        return 'orig-make';
    }
}
