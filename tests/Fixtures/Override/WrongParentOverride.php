<?php

namespace Aclips\ClassOverride\Tests\Fixtures\Override;

class WrongParentOverride extends \stdClass
{
    public function hello(): string
    {
        return 'wrong';
    }
}
