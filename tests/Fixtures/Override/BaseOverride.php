<?php

namespace Aclips\ClassOverride\Tests\Fixtures\Override;

class BaseOverride extends \Aclips\ClassOverride\Tests\Fixtures\Original\BaseClass
{
    public function baseValue(): int
    {
        return parent::baseValue() + 1000;
    }
}
