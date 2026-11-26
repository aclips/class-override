<?php

namespace Aclips\ClassOverride\Tests\Fixtures\Original;

class MultiA
{
    public function who(): string
    {
        return 'A';
    }
}

class MultiB
{
    public function who(): string
    {
        return 'B';
    }
}

class MultiSibling
{
    public function who(): string
    {
        return 'sibling';
    }
}
