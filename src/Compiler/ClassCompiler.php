<?php

namespace Aclips\ClassOverride\Compiler;

use Aclips\ClassOverride\Exception\OverrideException;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitorAbstract;
use PhpParser\PrettyPrinter\Standard;
use ReflectionClass;

final class ClassCompiler
{
    private const VIRTUAL_SUFFIX = '_acov_';

    private ClassFinder $finder;

    private Standard $printer;

    public function __construct(ClassFinder $finder)
    {
        $this->finder = $finder;
        $this->printer = new Standard();
    }

    public static function virtualFqcn(string $fqcn): string
    {
        $suffix = self::VIRTUAL_SUFFIX . substr(hash('sha256', $fqcn), 0, 12);
        $position = strrpos($fqcn, '\\');

        if ($position === false) {
            return $fqcn . $suffix;
        }

        return substr($fqcn, 0, $position + 1)
            . substr($fqcn, $position + 1)
            . $suffix;
    }

    /**
     * Generates PHP code for the source file with every configured class in it
     * renamed to its virtual name. All other declarations of the file are
     * preserved as they are.
     *
     * @param list<string> $configFqcns
     */
    public function compileOriginal(string $filePath, array $configFqcns): string
    {
        $stmts = $this->finder->parseFile($filePath);

        $traverser = new NodeTraverser();
        $traverser->addVisitor(new NameResolver());
        $stmts = $traverser->traverse($stmts);

        $classes = $this->finder->collectClasses($stmts);
        $configured = array_flip($configFqcns);

        $rename = [];
        $found = [];

        foreach ($configured as $fqcn => $true) {
            $nodes = $classes[$fqcn] ?? [];

            if ($nodes === []) {
                continue;
            }

            $found[] = $fqcn;

            foreach ($nodes as $node) {
                if ($node->isFinal()) {
                    throw new OverrideException(sprintf(
                        'Cannot override class "%s": the class is declared final in file "%s".',
                        $fqcn,
                        $filePath
                    ));
                }

                $this->assertParentExtensible($fqcn, $node, $classes, $filePath);

                $virtual = self::virtualFqcn($fqcn);
                $short = substr($virtual, strrpos($virtual, '\\') + 1);
                $rename[spl_object_id($node)] = $short;
            }
        }

        if ($found === []) {
            throw new OverrideException(sprintf(
                'None of the configured classes (%s) were found in file "%s".',
                implode(', ', $configFqcns),
                $filePath
            ));
        }

        if ($rename !== []) {
            $stmts = $this->renameDeclarations($stmts, $rename);
        }

        return $this->printer->prettyPrintFile($stmts);
    }

    /**
     * @param array<string, list<Class_>> $classes
     */
    private function assertParentExtensible(
        string $fqcn,
        Class_ $node,
        array $classes,
        string $filePath
    ): void {
        if ($node->extends === null) {
            return;
        }

        $parent = $node->extends->toString();
        $parentNodes = $classes[$parent] ?? [];

        if ($parentNodes !== []) {
            foreach ($parentNodes as $parentNode) {
                if ($parentNode->isFinal()) {
                    throw new OverrideException(sprintf(
                        'Cannot override class "%s": parent class "%s" is declared final in file "%s".',
                        $fqcn,
                        $parent,
                        $filePath
                    ));
                }
            }

            return;
        }

        if (!class_exists($parent, true)) {
            throw new OverrideException(sprintf(
                'Cannot compile class "%s" from file "%s": parent class "%s" was not found.',
                $fqcn,
                $filePath,
                $parent
            ));
        }

        if ((new ReflectionClass($parent))->isFinal()) {
            throw new OverrideException(sprintf(
                'Cannot override class "%s": parent class "%s" is declared final.',
                $fqcn,
                $parent
            ));
        }
    }

    /**
     * @param list<\PhpParser\Node\Stmt> $stmts
     * @param array<int, string> $rename spl object id => new short name
     * @return list<\PhpParser\Node\Stmt>
     */
    private function renameDeclarations(array $stmts, array $rename): array
    {
        $renamer = new class ($rename) extends NodeVisitorAbstract {
            public function __construct(private array $rename)
            {
            }

            public function enterNode(\PhpParser\Node $node): void
            {
                if ($node instanceof Class_
                    && $node->name !== null
                    && isset($this->rename[spl_object_id($node)])) {
                    $node->name = new \PhpParser\Node\Identifier($this->rename[spl_object_id($node)]);
                }
            }
        };

        $traverser = new NodeTraverser();
        $traverser->addVisitor($renamer);

        return $traverser->traverse($stmts);
    }
}
