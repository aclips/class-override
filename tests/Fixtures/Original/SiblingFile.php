<?php

namespace Aclips\ClassOverride\Tests\Fixtures\Original;

class SiblingBase
{
    public function tag(): string
    {
        return 'base';
    }
}

class SiblingChild extends SiblingBase
{
    public function childTag(): string
    {
        return 'child:' . parent::tag();
    }
}
