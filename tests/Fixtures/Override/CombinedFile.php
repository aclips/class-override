<?php

namespace Aclips\ClassOverride\Tests\Fixtures\Override;

class CombinedAOverride extends \Aclips\ClassOverride\Tests\Fixtures\Original\MultiA
{
    public function who(): string
    {
        return parent::who() . '-c';
    }
}

class CombinedBOverride extends \Aclips\ClassOverride\Tests\Fixtures\Original\MultiB
{
    public function who(): string
    {
        return parent::who() . '-c';
    }
}
