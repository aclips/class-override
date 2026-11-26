<?php

namespace Aclips\ClassOverride\Compiler;

use Aclips\ClassOverride\Exception\OverrideException;
use PhpParser\Node;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitorAbstract;
use PhpParser\PrettyPrinter\Standard;
use ReflectionClass;

final class ClassCompiler
{
    public const VERSION = '1';

    private const VIRTUAL_SUFFIX = '_acov_';

    private ClassFinder $finder;

    private Standard $printer;

    private MethodModifier $methodModifier;

    public function __construct(ClassFinder $finder)
    {
        $this->finder = $finder;
        $this->printer = new Standard();
        $this->methodModifier = new MethodModifier();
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
        return $this->compile($filePath, $configFqcns, []);
    }

    /**
     * Generates PHP code for the source file. Classes listed in $renameFqcns
     * that are declared in the file are renamed to their virtual names and get
     * their "replace" visibility changes applied. Classes listed in
     * $parentReplacements must be declared in the file and must extend the
     * expected parent; their parent is replaced with the virtual parent class.
     * All other declarations are preserved as they are.
     *
     * @param list<string> $renameFqcns
     * @param array<string, string> $parentReplacements child FQCN => expected parent FQCN
     * @param array<string, array<string, mixed>> $replaceByClass class FQCN => replace map
     */
    public function compile(
        string $filePath,
        array $renameFqcns = [],
        array $parentReplacements = [],
        array $replaceByClass = []
    ): string {
        $stmts = $this->finder->parseFile($filePath);

        $traverser = new NodeTraverser();
        $traverser->addVisitor(new NameResolver());
        $stmts = $traverser->traverse($stmts);

        $classes = $this->finder->collectClasses($stmts);

        $rename = [];
        $found = false;

        foreach ($renameFqcns as $fqcn) {
            $nodes = $classes[$fqcn] ?? [];

            if ($nodes === []) {
                continue;
            }

            $found = true;

            foreach ($nodes as $node) {
                if ($node->isFinal()) {
                    throw new OverrideException(sprintf(
                        'Cannot override class "%s": the class is declared final in file "%s".',
                        $fqcn,
                        $filePath
                    ));
                }

                $this->assertParentExtensible($fqcn, $node, $classes, $filePath);
                $this->methodModifier->apply($node, $replaceByClass[$fqcn] ?? [], $fqcn);

                $virtual = self::virtualFqcn($fqcn);
                $rename[spl_object_id($node)] = substr($virtual, strrpos($virtual, '\\') + 1);
            }
        }

        foreach ($parentReplacements as $childFqcn => $parentFqcn) {
            $nodes = $classes[$childFqcn] ?? [];

            if ($nodes === []) {
                throw new OverrideException(sprintf(
                    'Class "%s" not found in file "%s".',
                    $childFqcn,
                    $filePath
                ));
            }

            $found = true;
            $virtual = self::virtualFqcn($parentFqcn);

            foreach ($nodes as $node) {
                if ($node->extends === null) {
                    throw new OverrideException(sprintf(
                        'Class "%s" in file "%s" must extend "%s", but it does not declare a parent class.',
                        $childFqcn,
                        $filePath,
                        $parentFqcn
                    ));
                }

                $resolvedParent = $node->extends->toString();

                if ($resolvedParent !== $parentFqcn) {
                    throw new OverrideException(sprintf(
                        'Class "%s" in file "%s" must extend "%s", but extends "%s".',
                        $childFqcn,
                        $filePath,
                        $parentFqcn,
                        $resolvedParent
                    ));
                }

                $node->extends = new Node\Name\FullyQualified($virtual);
            }
        }

        if (!$found) {
            $expected = array_merge($renameFqcns, array_keys($parentReplacements));

            throw new OverrideException(sprintf(
                'None of the configured classes (%s) were found in file "%s".',
                implode(', ', $expected),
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
     * @param array<\PhpParser\Node> $stmts
     * @param array<int, string> $rename spl object id => new short name
     * @return array<\PhpParser\Node>
     */
    private function renameDeclarations(array $stmts, array $rename): array
    {
        $renamer = new class ($rename) extends NodeVisitorAbstract {
            /**
             * @param array<int, string> $rename
             */
            public function __construct(private array $rename)
            {
            }

            public function enterNode(\PhpParser\Node $node)
            {
                if (
                    $node instanceof Class_
                    && $node->name !== null
                    && isset($this->rename[spl_object_id($node)])
                ) {
                    $node->name = new \PhpParser\Node\Identifier($this->rename[spl_object_id($node)]);
                }

                return null;
            }
        };

        $traverser = new NodeTraverser();
        $traverser->addVisitor($renamer);

        return $traverser->traverse($stmts);
    }
}
