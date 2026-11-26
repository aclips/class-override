<?php

namespace Aclips\ClassOverride\Tests\Fixtures\Override;

class MultiAOverride extends \Aclips\ClassOverride\Tests\Fixtures\Original\MultiA
{
    public function who(): string
    {
        return parent::who() . '-o';
    }
}
