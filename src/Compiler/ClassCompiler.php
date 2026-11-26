<?php

namespace Aclips\ClassOverride\Compiler;

use Aclips\ClassOverride\Exception\OverrideException;
use PhpParser\Node;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitorAbstract;
use PhpParser\PrettyPrinter\Standard;
use ReflectionClass;

final class ClassCompiler
{
    /**
     * Version of the generated-code logic. Bump it whenever a change alters
     * the generated output for unchanged inputs, so the file cache stops
     * reusing files produced by an older compiler.
     */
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
     * Finds the class in the file that extends the given parent. Used to
     * discover the override class from its configured path, because the
     * configuration no longer contains the override class name.
     */
    public function discoverChildClass(string $filePath, string $parentFqcn): string
    {
        $stmts = $this->finder->parseFile($filePath);

        $traverser = new NodeTraverser();
        $traverser->addVisitor(new NameResolver());
        $stmts = $traverser->traverse($stmts);

        $classes = $this->finder->collectClasses($stmts);

        $candidates = [];

        foreach ($classes as $fqcn => $nodes) {
            foreach ($nodes as $node) {
                if ($node->extends !== null && $node->extends->toString() === $parentFqcn) {
                    $candidates[] = $fqcn;
                }
            }
        }

        if ($candidates === []) {
            throw new OverrideException(sprintf(
                'No class extending "%s" found in override file "%s".',
                $parentFqcn,
                $filePath
            ));
        }

        if (count($candidates) > 1) {
            throw new OverrideException(sprintf(
                'More than one class extending "%s" found in override file "%s": %s.',
                $parentFqcn,
                $filePath,
                implode(', ', $candidates)
            ));
        }

        return $candidates[0];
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
        $renamedFqcns = [];
        $found = false;

        foreach ($renameFqcns as $fqcn) {
            $nodes = $classes[$fqcn] ?? [];

            if ($nodes === []) {
                continue;
            }

            $found = true;
            $renamedFqcns[] = $fqcn;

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

                $position = strrpos($virtual, '\\');

                $rename[spl_object_id($node)] = $position === false
                    ? $virtual
                    : substr($virtual, $position + 1);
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

        $this->assertNoSubclassesOfRenamed($stmts, $renamedFqcns, $classes, $filePath);

        if ($rename !== []) {
            $stmts = $this->renameDeclarations($stmts, $rename);
        }

        $stmts = $this->rewriteFileConstants($stmts, $filePath);

        return $this->printer->prettyPrintFile($stmts);
    }

    /**
     * Rejects subclasses of a renamed class declared in the same file: their
     * parent name would disappear while the include is in progress, which
     * cannot be resolved without a fatal error.
     *
     * @param array<Node> $stmts
     * @param list<string> $renamedFqcns
     * @param array<string, list<Class_>> $classes
     */
    private function assertNoSubclassesOfRenamed(
        array $stmts,
        array $renamedFqcns,
        array $classes,
        string $filePath
    ): void {
        if ($renamedFqcns === []) {
            return;
        }

        $renamed = array_flip($renamedFqcns);

        $idToFqcn = [];
        foreach ($classes as $fqcn => $nodes) {
            foreach ($nodes as $node) {
                $idToFqcn[spl_object_id($node)] = $fqcn;
            }
        }

        $finder = new NodeFinder();

        foreach ($finder->findInstanceOf($stmts, Class_::class) as $node) {
            if ($node->extends === null || !isset($renamed[$node->extends->toString()])) {
                continue;
            }

            $subject = $node->name !== null
                ? ($idToFqcn[spl_object_id($node)] ?? $node->name->toString())
                : 'An anonymous class';

            throw new OverrideException(sprintf(
                '%s in file "%s" extends overridden class "%s". '
                . 'Subclasses of overridden classes must be declared in a separate file.',
                $node->name !== null ? sprintf('Class "%s"', $subject) : $subject,
                $filePath,
                $node->extends->toString()
            ));
        }
    }

    /**
     * Rewrites __FILE__ and __DIR__ to the original source location, because
     * the generated file lives in the cache directory. __CLASS__, __METHOD__
     * and __LINE__ are not rewritten and keep the documented limitations.
     *
     * @param array<Node> $stmts
     * @return array<Node>
     */
    private function rewriteFileConstants(array $stmts, string $filePath): array
    {
        $sourcePath = realpath($filePath) ?: $filePath;
        $sourceDir = dirname($sourcePath);

        $visitor = new class ($sourcePath, $sourceDir) extends NodeVisitorAbstract {
            public function __construct(private string $sourcePath, private string $sourceDir)
            {
            }

            public function enterNode(Node $node)
            {
                if ($node instanceof Node\Scalar\MagicConst\File) {
                    return new Node\Scalar\String_($this->sourcePath);
                }

                if ($node instanceof Node\Scalar\MagicConst\Dir) {
                    return new Node\Scalar\String_($this->sourceDir);
                }

                return null;
            }
        };

        $traverser = new NodeTraverser();
        $traverser->addVisitor($visitor);

        return $traverser->traverse($stmts);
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
