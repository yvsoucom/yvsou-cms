<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

require __DIR__ . '/vendor/autoload.php';

use PhpParser\ParserFactory;
use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Error;

$appDir = __DIR__ . '/app';
$testDir = __DIR__ . '/tests/Unit';

if (!is_dir($testDir)) mkdir($testDir, 0755, true);

function getPhpFiles($dir)
{
    $files = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir)
    );

    foreach ($iterator as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            $files[] = $file->getPathname();
        }
    }

    return $files;
}

function parseClass($code)
{
    $parser = (new ParserFactory())->createForNewestSupportedVersion();

    try {
        $ast = $parser->parse($code);
    } catch (Error $e) {
        echo "Parse error: {$e->getMessage()}\n";
        return null;
    }

    $visitor = new class extends NodeVisitorAbstract {

        public $className = null;
        public $namespace = null;
        public $methods = [];

        public function enterNode(Node $node)
        {
            if ($node instanceof Namespace_) {
                $this->namespace = $node->name->toString();
            }

            if ($node instanceof Class_) {
                $this->className = $node->name->toString();
            }

            if ($node instanceof ClassMethod) {
                $methodName = $node->name->toString();

                if ($node->isPublic() && $methodName !== '__construct') {
                    $this->methods[] = $methodName;
                }
            }
        }
    };

    $traverser = new NodeTraverser();
    $traverser->addVisitor($visitor);
    $traverser->traverse($ast);

    return [
        'class' => $visitor->className,
        'namespace' => $visitor->namespace,
        'methods' => $visitor->methods,
    ];
}

foreach (getPhpFiles($appDir) as $file) {

    echo "SOURCE: $file\n";

    $code = file_get_contents($file);

    if ($code === false) {
        echo "Skipped (unable to read source)\n\n";
        continue;
    }

    $info = parseClass($code);

    if (!$info || !$info['class']) {
        echo "Skipped (no named class)\n\n";
        continue;
    }

    $class = $info['class'];
    $namespace = $info['namespace'];
    $methods = array_values(array_unique($info['methods']));

    $relative = substr($file, strlen($appDir) + 1);
    $testRelative = preg_replace('/\.php$/', 'Test.php', $relative);
    $testFile = $testDir . DIRECTORY_SEPARATOR . $testRelative;

    echo "TEST  : $testFile\n";

    // Never replace an existing test: it may contain hand-written coverage.
    if (file_exists($testFile)) {
        echo "Skipped (test already exists; existing test preserved)\n\n";
        continue;
    }

    $relativeDirectory = dirname($relative);
    $testNamespace = 'Tests\\Unit';

    if ($relativeDirectory !== '.') {
        $testNamespace .= '\\' . str_replace(
            DIRECTORY_SEPARATOR,
            '\\',
            $relativeDirectory
        );
    }

    $testCode = "<?php\n\n";
    $testCode .= "namespace $testNamespace;\n\n";
    $testCode .= "use PHPUnit\\Framework\\TestCase;\n";
    $testCode .= "use PHPUnit\\Framework\\Attributes\\Test;\n";

    if ($namespace) {
        $testCode .= "use $namespace\\$class;\n";
    }

    $testCode .= "\nclass {$class}Test extends TestCase\n{\n";

    if ($methods !== []) {
        $testCode .= "\n";
        foreach ($methods as $method) {
            $testCode .= "    #[Test]\n";
            $testCode .= "    public function test_$method(): void\n";
            $testCode .= "    {\n";
            $testCode .= "        \$this->markTestIncomplete('TODO: implement a meaningful test for {$class}::{$method}().');\n";
            $testCode .= "    }\n\n";
        }
    } else {
        $testCode .= "    #[Test]\n";
        $testCode .= "    public function test_class_can_be_loaded(): void\n";
        $testCode .= "    {\n";
        $testCode .= "        \$this->assertTrue(class_exists({$class}::class));\n";
        $testCode .= "    }\n";
    }

    $testCode .= "}\n";

    $directory = dirname($testFile);
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        echo "Skipped (unable to create test directory)\n\n";
        continue;
    }

    // Exclusive creation protects against overwriting a file created after the
    // existence check (for example, by another generator process).
    $handle = @fopen($testFile, 'x');

    if ($handle === false) {
        echo "Skipped (test file already exists or cannot be created)\n\n";
        continue;
    }

    try {
        if (fwrite($handle, $testCode) === false) {
            throw new RuntimeException("Unable to write generated test: $testFile");
        }
    } finally {
        fclose($handle);
    }

    echo "Generated ✔\n\n";
}

echo "DONE. Existing tests were never overwritten.\n";
