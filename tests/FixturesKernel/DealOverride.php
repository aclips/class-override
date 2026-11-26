<?php

namespace Bitrix\KernelLocal;

class DealOverride extends \Bitrix\Kernel\Deal
{
    public function value(): string
    {
        return 'kernel-override';
    }
}
