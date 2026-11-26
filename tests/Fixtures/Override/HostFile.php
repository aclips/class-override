<?php

namespace Aclips\ClassOverride\Tests\Fixtures\Override;

class HostHelper
{
    public function helperTag(): string
    {
        return 'helper';
    }
}

class HostOverride extends \Aclips\ClassOverride\Tests\Fixtures\Original\HostClass
{
}
