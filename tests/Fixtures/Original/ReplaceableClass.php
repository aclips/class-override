<?php

namespace Aclips\ClassOverride\Tests\Fixtures\Original;

class ReplaceableClass
{
    protected function visibilityProbe(): string
    {
        return 'orig';
    }

    public function callProbe(): string
    {
        return $this->visibilityProbe();
    }
}
