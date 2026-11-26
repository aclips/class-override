<?php

namespace Aclips\ClassOverride\Tests\Fixtures\Original;

class SameOriginal
{
    public function tag(): string
    {
        return 'orig';
    }
}

class SameOverride extends SameOriginal
{
    public function tag(): string
    {
        return 'override:' . parent::tag();
    }
}
