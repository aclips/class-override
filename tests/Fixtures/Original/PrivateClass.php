<?php

namespace Aclips\ClassOverride\Tests\Fixtures\Original;

class PrivateClass
{
    private function hidden(): string
    {
        return 'orig-hidden';
    }

    public function reveal(): string
    {
        return $this->hidden();
    }
}
