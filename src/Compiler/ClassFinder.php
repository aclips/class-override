<?php

namespace Aclips\ClassOverride\Compiler;

use Aclips\ClassOverride\Exception\OverrideException;
use PhpParser\Error;
use PhpParser\Node;
use PhpParser\Node\Stmt\Class_;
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
        $stmts = $this->parseFile($filePath);
        $classes = $this->collectClasses($stmts);
        $found = $classes[$fqcn] ?? [];

        if ($found === []) {
            throw new OverrideException(sprintf(
                'Class "%s" not found in file "%s".',
                $fqcn,
                $filePath
            ));
        }

        if (count($found) > 1) {
            throw new OverrideException(sprintf(
                'Class "%s" is declared more than once in file "%s"; the declaration is ambiguous.',
                $fqcn,
                $filePath
            ));
        }

        return new ClassMatch($stmts, $found[0]);
    }

    /**
     * Collects every named class declaration in the statements, keyed by the
     * fully qualified name of the class. Interfaces, traits, enums and
     * anonymous classes are not included. A key may map to several nodes when
     * the same name is declared more than once in the file.
     *
     * @param array<Node> $stmts
     * @return array<string, list<Class_>>
     */
    public function collectClasses(array $stmts): array
    {
        $collector = new class extends NodeVisitorAbstract {
            /** @var array<string, list<Class_>> */
            public array $classes = [];

            private ?string $namespace = null;

            public function enterNode(Node $node)
            {
                if ($node instanceof Node\Stmt\Namespace_) {
                    $this->namespace = $node->name !== null ? $node->name->toString() : null;
                }

                if (!$node instanceof Class_ || $node->name === null) {
                    return null;
                }

                $name = $node->name->toString();
                $full = $this->namespace !== null ? $this->namespace . '\\' . $name : $name;

                $this->classes[$full][] = $node;

                return null;
            }

            public function leaveNode(Node $node)
            {
                if ($node instanceof Node\Stmt\Namespace_) {
                    $this->namespace = null;
                }

                return null;
            }
        };

        $traverser = new NodeTraverser();
        $traverser->addVisitor($collector);
        $traverser->traverse($stmts);

        return $collector->classes;
    }

    /**
     * @return list<Node\Stmt>
     */
    public function parseFile(string $filePath): array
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
