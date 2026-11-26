<?php

namespace Aclips\ClassOverride\Compiler;

use Aclips\ClassOverride\Exception\OverrideException;
use PhpParser\Modifiers;
use PhpParser\Node\Stmt\Class_;

final class MethodModifier
{
    private const VISIBILITIES = ['public', 'protected', 'private'];

    /**
     * Applies visibility changes from a "replace" map to the methods of the
     * class declaration. The class node is modified in place.
     *
     * @param array<string, mixed> $replace
     */
    public function apply(Class_ $class, array $replace, string $classFqcn): void
    {
        foreach ($replace as $methodName => $settings) {
            $visibility = $this->validateSettings($methodName, $settings, $classFqcn);
            $method = $this->findMethod($class, (string) $methodName, $classFqcn);

            if ($method->isFinal()) {
                throw new OverrideException(sprintf(
                    'Cannot change visibility of method "%s" in class "%s": the method is declared final.',
                    $methodName,
                    $classFqcn
                ));
            }

            $method->flags = ($method->flags
                & ~(Modifiers::PUBLIC | Modifiers::PROTECTED | Modifiers::PRIVATE))
                | $this->flagFor($visibility);
        }
    }

    /**
     * @param mixed $settings
     * @return string one of public, protected, private
     */
    private function validateSettings(mixed $methodName, mixed $settings, string $classFqcn): string
    {
        if (!is_string($methodName) || !preg_match('/^[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*$/', $methodName)) {
            throw new OverrideException(sprintf(
                'Invalid method name in "replace" for class "%s", got %s.',
                $classFqcn,
                is_string($methodName) ? "\"$methodName\"" : get_debug_type($methodName)
            ));
        }

        if (!is_array($settings)) {
            throw new OverrideException(sprintf(
                'Replace settings for method "%s" of class "%s" must be an array, got %s.',
                $methodName,
                $classFqcn,
                get_debug_type($settings)
            ));
        }

        foreach ($settings as $key => $value) {
            if ($key !== 'visibility') {
                throw new OverrideException(sprintf(
                    'Unknown key %s in replace settings for method "%s" of class "%s".',
                    is_string($key) ? "'$key'" : var_export($key, true),
                    $methodName,
                    $classFqcn
                ));
            }
        }

        if (!array_key_exists('visibility', $settings)) {
            throw new OverrideException(sprintf(
                'Replace settings for method "%s" of class "%s" are missing required key \'visibility\'.',
                $methodName,
                $classFqcn
            ));
        }

        $visibility = $settings['visibility'];

        if (!is_string($visibility) || !in_array($visibility, self::VISIBILITIES, true)) {
            throw new OverrideException(sprintf(
                'Invalid visibility %s for method "%s" of class "%s": allowed values are public, protected, private.',
                is_string($visibility) ? "\"$visibility\"" : get_debug_type($visibility),
                $methodName,
                $classFqcn
            ));
        }

        return $visibility;
    }

    private function findMethod(Class_ $class, string $methodName, string $classFqcn): \PhpParser\Node\Stmt\ClassMethod
    {
        $matches = [];

        foreach ($class->getMethods() as $method) {
            if (strtolower($method->name->toString()) === strtolower($methodName)) {
                $matches[] = $method;
            }
        }

        if ($matches === []) {
            throw new OverrideException(sprintf(
                'Method "%s" not found in class "%s". replace only changes methods declared '
                . 'directly in the class; methods from traits or parent classes cannot be changed.',
                $methodName,
                $classFqcn
            ));
        }

        if (count($matches) > 1) {
            throw new OverrideException(sprintf(
                'Method "%s" is declared more than once in class "%s".',
                $methodName,
                $classFqcn
            ));
        }

        return $matches[0];
    }

    private function flagFor(string $visibility): int
    {
        return match ($visibility) {
            'public' => Modifiers::PUBLIC,
            'protected' => Modifiers::PROTECTED,
            'private' => Modifiers::PRIVATE,
            default => throw new OverrideException(sprintf(
                'Invalid visibility "%s": allowed values are public, protected, private.',
                $visibility
            )),
        };
    }
}
