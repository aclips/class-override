<?php

namespace Aclips\ClassOverride\Compiler;

use Aclips\ClassOverride\Exception\OverrideException;
use PhpParser\Error;
use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PhpParser\Parser;
use PhpParser\ParserFactory;

final class ClassFinder
{
    private Parser $parser;

    public function __construct()
    {
        $this->parser = (new ParserFactory())->createForNewestSupportedVersion();
    }

    public function find(string $filePath, string $fqcn): ClassMatch
    {
        $stmts = $this->parse($filePath);

        $collector = new class ($fqcn) extends NodeVisitorAbstract {
            /** @var list<array{0: Node\Stmt\Class_, 1: string|null}> */
            public array $matches = [];

            private ?string $namespace = null;

            public function __construct(private string $fqcn)
            {
            }

            public function enterNode(Node $node): void
            {
                if ($node instanceof Node\Stmt\Namespace_) {
                    $this->namespace = $node->name !== null ? $node->name->toString() : null;
                }

                if (!$node instanceof Node\Stmt\Class_ || $node->name === null) {
                    return;
                }

                $name = $node->name->toString();
                $full = $this->namespace !== null ? $this->namespace . '\\' . $name : $name;

                if ($full === $this->fqcn) {
                    $this->matches[] = [$node, $this->namespace];
                }
            }

            public function leaveNode(Node $node): void
            {
                if ($node instanceof Node\Stmt\Namespace_) {
                    $this->namespace = null;
                }
            }
        };

        $traverser = new NodeTraverser();
        $traverser->addVisitor($collector);
        $traverser->traverse($stmts);

        if ($collector->matches === []) {
            throw new OverrideException(sprintf(
                'Class "%s" not found in file "%s".',
                $fqcn,
                $filePath
            ));
        }

        if (count($collector->matches) > 1) {
            throw new OverrideException(sprintf(
                'Class "%s" is declared more than once in file "%s"; the declaration is ambiguous.',
                $fqcn,
                $filePath
            ));
        }

        return new ClassMatch($stmts, $collector->matches[0][0]);
    }

    /**
     * @return list<Node\Stmt>
     */
    private function parse(string $filePath): array
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new OverrideException(sprintf(
                'Cannot read PHP source file "%s": the file does not exist or is not readable.',
                $filePath
            ));
        }

        $code = file_get_contents($filePath);

        if ($code === false) {
            throw new OverrideException(sprintf(
                'Cannot read PHP source file "%s": file_get_contents() failed.',
                $filePath
            ));
        }

        try {
            $stmts = $this->parser->parse($code);
        } catch (Error $e) {
            throw new OverrideException(sprintf(
                'Cannot parse PHP source file "%s" at line %d: %s',
                $filePath,
                $e->getStartLine(),
                $e->getRawMessage()
            ), 0, $e);
        }

        if ($stmts === null) {
            throw new OverrideException(sprintf(
                'Cannot parse PHP source file "%s": the parser returned no statements.',
                $filePath
            ));
        }

        return $stmts;
    }
}
