<?php

namespace Aclips\ClassOverride\Tests\Fixtures\Original;

class Throwing
{
    public function tag(): string
    {
        return 'throwing';
    }
}

throw new \RuntimeException('source top-level failure');
