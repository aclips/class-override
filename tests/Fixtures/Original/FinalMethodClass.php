<?php

namespace Aclips\ClassOverride\Tests\Fixtures\Original;

class FinalMethodClass
{
    final public function locked(): string
    {
        return 'locked';
    }
}
