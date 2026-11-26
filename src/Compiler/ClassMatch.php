<?php

namespace Aclips\ClassOverride\Compiler;

use PhpParser\Node\Stmt\Class_;

/**
 * A found class declaration together with the statements of the source file
 * that contains it. The class node is part of the statements array, so
 * modifications of the node are reflected when the statements are printed.
 */
final readonly class ClassMatch
{
    /**
     * @param list<\PhpParser\Node\Stmt> $stmts
     */
    public function __construct(
        public array $stmts,
        public Class_ $class
    ) {
    }
}
