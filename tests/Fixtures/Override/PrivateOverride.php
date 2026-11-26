<?php

namespace Aclips\ClassOverride\Tests\Fixtures\Override;

class PrivateOverride extends \Aclips\ClassOverride\Tests\Fixtures\Original\PrivateClass
{
    public function hidden(): string
    {
        return 'override-hidden';
    }
}
