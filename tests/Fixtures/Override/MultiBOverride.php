<?php

namespace Aclips\ClassOverride\Tests\Fixtures\Override;

class MultiBOverride extends \Aclips\ClassOverride\Tests\Fixtures\Original\MultiB
{
    public function who(): string
    {
        return parent::who() . '-o';
    }
}
