<?php

namespace Aclips\ClassOverride;

use Aclips\ClassOverride\Exception\OverrideException;

final class Loader
{
    public function __construct(private array $config)
    {
    }

    public function load(string $class): void
    {
        if (!array_key_exists($class, $this->config)) {
            return;
        }

        if (class_exists($class, false)) {
            throw new OverrideException(sprintf(
                'Cannot override class "%s": the class is already declared. '
                . 'Initialize ClassOverride before the target class is loaded.',
                $class
            ));
        }

        if (interface_exists($class, false)) {
            throw new OverrideException(sprintf(
                'Cannot override "%s": the name is already declared as an interface.',
                $class
            ));
        }

        if (trait_exists($class, false)) {
            throw new OverrideException(sprintf(
                'Cannot override "%s": the name is already declared as a trait.',
                $class
            ));
        }

        if (enum_exists($class, false)) {
            throw new OverrideException(sprintf(
                'Cannot override "%s": the name is already declared as an enum.',
                $class
            ));
        }
    }
}
