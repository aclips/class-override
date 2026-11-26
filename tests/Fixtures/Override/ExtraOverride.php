<?php

namespace Aclips\ClassOverride\Tests\Fixtures\Override;

class ExtraOverride extends \SecondVendor\Extra\ExtraClass
{
    public function extra(): string
    {
        return 'extra-override';
    }
}
