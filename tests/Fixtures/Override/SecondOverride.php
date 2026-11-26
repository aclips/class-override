<?php

namespace Aclips\ClassOverride\Tests\Fixtures\Override;

class SecondOverride extends \Aclips\ClassOverride\Tests\Fixtures\Original\SecondClass
{
    public function value(): int
    {
        return parent::value() + 10;
    }
}
