<?php

namespace Aclips\ClassOverride\Tests\Fixtures\Override;

class BasicOverride extends \Aclips\ClassOverride\Tests\Fixtures\Original\BasicClass
{
    public function hello(): string
    {
        return 'override:' . parent::hello();
    }

    public static function make(): string
    {
        return 'override-make:' . parent::make();
    }
}
