<?php

namespace Aclips\ClassOverride\Tests;

use Aclips\ClassOverride\Cache\FileCache;
use Aclips\ClassOverride\Exception\OverrideException;
use PHPUnit\Framework\TestCase;

final class FileCacheTest extends TestCase
{
    private string $directory;

    private FileCache $cache;

    /** @var list<string> */
    private array $sourceFiles = [];

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/class-override-filecache-' . uniqid('', true);
        $this->cache = new FileCache($this->directory);
    }

    protected function tearDown(): void
    {
        foreach ($this->sourceFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        $this->removeDirectory($this->directory);
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        foreach (scandir($directory) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory . '/' . $entry;

            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                unlink($path);
            }
        }

        rmdir($directory);
    }

    private function sourceFile(string $contents): string
    {
        $path = sys_get_temp_dir() . '/filecache-source-' . uniqid('', true) . '.php';
        file_put_contents($path, $contents);
        $this->sourceFiles[] = $path;

        return $path;
    }

    public function testDefaultDirectoryUsesTemporaryDirectory(): void
    {
        $default = FileCache::defaultDirectory();

        $this->assertStringStartsWith(sys_get_temp_dir(), $default);
        $this->assertStringContainsString('aclips-class-override', $default);
        $this->assertStringEndsWith((string) (int) getmyuid(), $default);
    }

    public function testVerifyOwnershipAcceptsOwnFile(): void
    {
        $path = $this->cache->write('own', 'contents');

        $this->cache->verifyOwnership($path);
        $this->addToAssertionCount(1);
    }

    public function testVerifyOwnershipRejectsMissingFile(): void
    {
        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('owned');

        $this->cache->verifyOwnership($this->directory . '/missing.php');
    }

    public function testKeyIsDeterministic(): void
    {
        $path = $this->sourceFile('<?php class A {}');
        $factors = ['rename' => ['A'], 'parents' => [], 'replace' => []];

        $this->assertSame(
            $this->cache->sourceKey($path, $factors),
            $this->cache->sourceKey($path, $factors)
        );
    }

    public function testKeyIsSha256Hash(): void
    {
        $path = $this->sourceFile('<?php class A {}');

        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{64}$/',
            $this->cache->sourceKey($path, [])
        );
    }

    public function testKeyChangesWhenSourceContentChanges(): void
    {
        $path = $this->sourceFile('<?php class A { public function m() { return 1; } }');
        $before = $this->cache->sourceKey($path, []);

        file_put_contents($path, '<?php class A { public function m() { return 2; } }');

        $this->assertNotSame($before, $this->cache->sourceKey($path, []));
    }

    public function testKeyChangesWhenSourcePathChanges(): void
    {
        $first = $this->sourceFile('<?php class A {}');
        $second = $this->sourceFile('<?php class A {}');

        $this->assertNotSame(
            $this->cache->sourceKey($first, []),
            $this->cache->sourceKey($second, [])
        );
    }

    public function testKeyChangesWhenCompileFactorsChange(): void
    {
        $path = $this->sourceFile('<?php class A {}');

        $first = $this->cache->sourceKey(
            $path,
            ['rename' => ['A'], 'replace' => []]
        );
        $second = $this->cache->sourceKey(
            $path,
            ['rename' => ['A'], 'replace' => ['A' => ['m' => ['visibility' => 'public']]]]
        );

        $this->assertNotSame($first, $second);
    }

    public function testKeyChangesWhenConfiguredClassesChange(): void
    {
        $path = $this->sourceFile('<?php class A {} class B {}');

        $first = $this->cache->sourceKey($path, ['rename' => ['A']]);
        $second = $this->cache->sourceKey($path, ['rename' => ['A', 'B']]);

        $this->assertNotSame($first, $second);
    }

    public function testFileReturnsPathInsideDirectory(): void
    {
        $this->assertSame(
            $this->directory . '/abc123.php',
            $this->cache->file('abc123')
        );
    }

    public function testWriteCreatesFileWithContents(): void
    {
        $path = $this->cache->write('k1', '<?php echo 1;');

        $this->assertSame($this->directory . '/k1.php', $path);
        $this->assertFileExists($path);
        $this->assertSame('<?php echo 1;', file_get_contents($path));
    }

    public function testWriteCreatesMissingDirectory(): void
    {
        $this->assertDirectoryDoesNotExist($this->directory);

        $this->cache->write('k2', 'contents');

        $this->assertDirectoryExists($this->directory);
    }

    public function testWriteIsIdempotentAndLeavesNoTemporaryFiles(): void
    {
        $first = $this->cache->write('k3', 'original');
        $second = $this->cache->write('k3', 'different');

        $this->assertSame($first, $second);
        $this->assertSame('original', file_get_contents($first));

        $entries = array_filter(
            scandir($this->directory) ?: [],
            static fn (string $entry): bool => $entry !== '.' && $entry !== '..'
        );
        sort($entries);

        $this->assertSame(['k3.php'], $entries);
    }

    public function testWriteThrowsWhenDirectoryCannotBeCreated(): void
    {
        $blocker = $this->sourceFile('not a directory');
        $cache = new FileCache($blocker . '/nested');

        $this->expectException(OverrideException::class);
        $this->expectExceptionMessage('cache directory');

        $cache->write('k4', 'contents');
    }
}
