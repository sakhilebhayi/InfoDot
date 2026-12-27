<?php

// Refactoring baseline (Phase 1): read-only. For each PHP file under app/, prints size, methods, cyclomatic complexity
// (1 + each if, elseif, loop, case, catch, ternary, ??, &&, ||, match arm), longest method and imports as TSV.
// Usage: php docs/programme/refactoring/tools/measure.php "$PWD" > app.tsv
require $argv[1].'/vendor/autoload.php';
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;

$root = $argv[1];
$parser = (new ParserFactory)->createForNewestSupportedVersion();
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/app"));
echo implode("\t", ['path', 'lines', 'methods', 'public', 'max_cc', 'sum_cc', 'max_method_lines', 'imports', 'purpose']),"\n";
foreach ($it as $f) {
    if ($f->getExtension() !== 'php') {
        continue;
    }
    $code = file_get_contents($f);
    $rel = substr($f->getPathname(), strlen($root) + 1);
    try {
        $ast = $parser->parse($code);
    } catch (Throwable $e) {
        echo "$rel\tPARSE_ERROR\n";

        continue;
    }
    $v = new class extends NodeVisitorAbstract
    {
        public $methods = 0;

        public $public = 0;

        public $maxcc = 0;

        public $sumcc = 0;

        public $maxlen = 0;

        public $imports = 0;

        public $purpose = '';

        public $cc = null;

        public function enterNode(Node $n)
        {
            if ($n instanceof Node\Stmt\Use_ || $n instanceof Node\Stmt\GroupUse) {
                $this->imports += count($n->uses);
            }
            if ($n instanceof Node\Stmt\ClassLike && $this->purpose === '' && ($d = $n->getDocComment())) {
                $t = trim(preg_replace('/^\s*\/?\*+\/?\s?/m', '', $d->getText()));
                $this->purpose = mb_substr(preg_replace('/\s+/', ' ', strtok($t, "\n")), 0, 140);
            }
            if ($n instanceof Node\Stmt\ClassMethod || $n instanceof Node\Stmt\Function_) {
                $this->methods++;
                if ($n instanceof Node\Stmt\ClassMethod && $n->isPublic()) {
                    $this->public++;
                }
                $cc = 1;
                $finder = new NodeFinder;
                foreach ($finder->find($n->stmts ?? [], fn ($x) => $x instanceof Node\Stmt\If_ || $x instanceof Node\Stmt\ElseIf_ || $x instanceof Node\Stmt\For_ || $x instanceof Node\Stmt\Foreach_ || $x instanceof Node\Stmt\While_ || $x instanceof Node\Stmt\Do_ || $x instanceof Node\Stmt\Case_ || $x instanceof Node\Stmt\Catch_ || $x instanceof Node\Expr\Ternary || $x instanceof Node\Expr\BinaryOp\BooleanAnd || $x instanceof Node\Expr\BinaryOp\BooleanOr || $x instanceof Node\Expr\BinaryOp\LogicalAnd || $x instanceof Node\Expr\BinaryOp\LogicalOr || $x instanceof Node\Expr\BinaryOp\Coalesce || $x instanceof Node\MatchArm) as $_) {
                    $cc++;
                }
                $this->maxcc = max($this->maxcc, $cc);
                $this->sumcc += $cc;
                $this->maxlen = max($this->maxlen, $n->getEndLine() - $n->getStartLine() + 1);
            }
        }
    };
    $t = new NodeTraverser;
    $t->addVisitor($v);
    $t->traverse($ast);
    echo implode("\t", [$rel, substr_count($code, "\n") + 1, $v->methods, $v->public, $v->maxcc, $v->sumcc, $v->maxlen, $v->imports, str_replace("\t", ' ', $v->purpose)]),"\n";
}
