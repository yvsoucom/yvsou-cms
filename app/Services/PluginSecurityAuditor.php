<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

namespace App\Services;

use PhpParser\Error;
use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;

/**
 * Static deny-list audit for plugin source.
 *
 * This is a safety gate, not a sandbox. PHP plugins run in the Core process;
 * only process/container isolation can enforce a hard security boundary.
 */
class PluginSecurityAuditor
{
    private const FORBIDDEN_CLASSES = [
        'Illuminate\\Support\\Facades\\DB',
        'Illuminate\\Support\\Facades\\Schema',
        'Illuminate\\Database\\Eloquent\\Model',
        'Illuminate\\Database\\Capsule\\Manager',
        'PDO',
        'mysqli',
    ];

    private const FORBIDDEN_FUNCTIONS = [
        'db', 'mysqli_connect', 'pg_connect', 'sqlsrv_connect', 'mysql_connect',
    ];

    public function audit(string $pluginPath): array
    {
        if (!is_dir($pluginPath)) {
            return $this->result([[
                'file' => $pluginPath, 'line' => null, 'rule' => 'plugin.path.invalid',
                'message' => 'Plugin directory does not exist.',
            ]]);
        }

        $parser = (new ParserFactory())->createForNewestSupportedVersion();
        $findings = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($pluginPath, RecursiveDirectoryIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
                continue;
            }

            $path = $file->getPathname();
            $source = file_get_contents($path);
            if ($source === false) {
                $findings[] = $this->finding($path, null, 'source.unreadable', 'PHP source could not be read.');
                continue;
            }

            try {
                $ast = $parser->parse($source) ?? [];
                $traverser = new NodeTraverser();
                $traverser->addVisitor(new NameResolver());
                $traverser->addVisitor(new class($path, $findings) extends NodeVisitorAbstract {
                    private string $path;
                    private array $findings;

                    public function __construct(string $path, array &$findings)
                    {
                        $this->path = $path;
                        $this->findings =& $findings;
                    }

                    public function enterNode(Node $node)
                    {
                        $forbidden = array_map('strtolower', PluginSecurityAuditor::forbiddenClasses());

                        if ($node instanceof StaticCall && $node->class instanceof Name) {
                            $class = strtolower(ltrim($node->class->toString(), '\\'));
                            if (in_array($class, $forbidden, true) || in_array($class, ['db', 'schema'], true) || str_ends_with($class, '\\db') || str_ends_with($class, '\\schema') || str_starts_with($class, 'app\\models\\')) {
                                $this->findings[] = [
                                    'file' => $this->path, 'line' => $node->getStartLine(),
                                    'rule' => 'core.database.direct-access',
                                    'message' => 'Direct Core database, schema, or Core model access is forbidden. Use the approved Core service contract.',
                                ];
                            }
                        }

                        if ($node instanceof Node\Scalar\String_
                            && (str_contains(strtolower($node->value), 'plugincoreaccess')
                                || str_contains(strtolower($node->value), 'plugincoreoperationregistry'))) {
                            $this->findings[] = [
                                'file' => $this->path, 'line' => $node->getStartLine(),
                                'rule' => 'core.access.capability-resolution',
                                'message' => 'Plugins may not resolve Core access capabilities or the operation registry by service-container string.',
                            ];
                        }

                        if ($node instanceof Node\Expr\ClassConstFetch && $node->class instanceof Name
                            && in_array(strtolower(ltrim($node->class->toString(), '\\')), [
                                'app\\services\\plugins\\plugincoreaccess',
                                'app\\services\\plugins\\plugincoreoperationregistry',
                            ], true)) {
                            $this->findings[] = [
                                'file' => $this->path, 'line' => $node->getStartLine(),
                                'rule' => 'core.access.capability-resolution',
                                'message' => 'Plugins may not resolve Core access capabilities or the operation registry from the container.',
                            ];
                        }

                        if ($node instanceof Node\Param && $node->type instanceof Name
                            && strtolower(ltrim($node->type->toString(), '\\')) === 'app\\services\\plugins\\plugincoreoperationregistry') {
                            $this->findings[] = [
                                'file' => $this->path, 'line' => $node->getStartLine(),
                                'rule' => 'core.access.registry-injection',
                                'message' => 'Plugins cannot receive the Core operation registry; they receive only their own Core access capability.',
                            ];
                        }

                        if ($node instanceof StaticCall && $node->class instanceof Name
                            && strtolower(ltrim($node->class->toString(), '\\')) === 'app\\services\\plugins\\plugincoreoperationregistry') {
                            $this->findings[] = [
                                'file' => $this->path, 'line' => $node->getStartLine(),
                                'rule' => 'core.access.registry-access',
                                'message' => 'Plugins cannot register or invoke Core operation handlers directly.',
                            ];
                        }

                        if ($node instanceof FuncCall && $node->name instanceof Name
                            && (in_array(strtolower($node->name->toString()), PluginSecurityAuditor::forbiddenFunctions(), true)
                                || str_ends_with(strtolower($node->name->toString()), '\\db'))) {
                            $this->findings[] = [
                                'file' => $this->path, 'line' => $node->getStartLine(),
                                'rule' => 'database.connection-helper',
                                'message' => 'Direct database connection helpers are forbidden.',
                            ];
                        }

                        if ($node instanceof FuncCall && $node->name instanceof Name
                            && in_array(strtolower($node->name->toString()), ['app', 'resolve'], true)
                            && isset($node->args[0])
                            && $node->args[0]->value instanceof Node\Scalar\String_
                            && in_array(strtolower($node->args[0]->value->value), ['db', 'database', 'db.connection'], true)) {
                            $this->findings[] = [
                                'file' => $this->path, 'line' => $node->getStartLine(),
                                'rule' => 'database.container-resolution',
                                'message' => 'Resolving the database connection from the service container is forbidden.',
                            ];
                        }

                        if ($node instanceof FuncCall && $node->name instanceof Name
                            && in_array(strtolower($node->name->toString()), ['class_alias'], true)) {
                            $this->findings[] = [
                                'file' => $this->path, 'line' => $node->getStartLine(),
                                'rule' => 'dynamic.class-alias',
                                'message' => 'Dynamic class aliases are not permitted in plugin source.',
                            ];
                        }

                        

                        if ($node instanceof New_ && $node->class instanceof Name
                            && in_array(strtolower(ltrim($node->class->toString(), '\\')), $forbidden, true)) {
                            $this->findings[] = [
                                'file' => $this->path, 'line' => $node->getStartLine(),
                                'rule' => 'database.connection-constructor',
                                'message' => 'Creating a direct database connection is forbidden.',
                            ];
                        }

                        if ($node instanceof Node\Stmt\Class_ && $node->extends instanceof Name
                            && (str_starts_with(strtolower($node->extends->toString()), 'app\\models\\')
                                || strtolower($node->extends->toString()) === 'illuminate\\database\\eloquent\\model')) {
                            $this->findings[] = [
                                'file' => $this->path, 'line' => $node->getStartLine(),
                                'rule' => 'core.model.inheritance',
                                'message' => 'Plugins may not extend Core Eloquent models; use Core services.',
                            ];
                        }

                        return null;
                    }
                });
                $traverser->traverse($ast);
            } catch (Error $exception) {
                $findings[] = $this->finding(
                    $path, $exception->getStartLine(), 'php.parse-error',
                    'PHP source cannot be parsed: ' . $exception->getMessage()
                );
            } catch (Throwable $exception) {
                $findings[] = $this->finding($path, null, 'audit.internal-error', 'The source audit could not complete.');
                report($exception);
            }
        }

        return $this->result($findings);
    }

    public static function forbiddenClasses(): array
    {
        return self::FORBIDDEN_CLASSES;
    }

    public static function forbiddenFunctions(): array
    {
        return self::FORBIDDEN_FUNCTIONS;
    }

    private function finding(string $file, ?int $line, string $rule, string $message): array
    {
        return compact('file', 'line', 'rule', 'message');
    }

    private function result(array $findings): array
    {
        return [
            'passed' => $findings === [],
            'errors' => count($findings),
            'warnings' => 0,
            'findings' => $findings,
        ];
    }
}
