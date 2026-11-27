<?php declare(strict_types = 1);

// Inserts `$__tp = \OriPhpstan\Nette\Prof\TP::in('<region>|<Class>::<method>');` at the start of the methods of the
// snapshot's classes, on the same line (line numbers kept). usage: php instrument.php <lib dir>

use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;

$lib = rtrim($argv[1], '/');
require $lib . '/vendor/autoload.php';

// [path regex relative to src, region, which methods: public|all]
$rules = [
	['#^Prof/#', null, ''],
	['#^Tracing/Compose/#', null, ''], // hand-patched (Composer body, joins)
	['#^Tracing/Summary/SummaryBuilder\.php$#', 'core:summary', 'public'],
	['#^Tracing/Summary/MethodSummaries\.php$#', 'core:summaries-index', 'public:methodNodesByLine,functionNodes,scriptNode'],
	['#^Tracing/Parse/SharedRichParser\.php$#', 'core:parse', 'public'],
	['#^Tracing/#', null, ''],
	['#^NetteTracing/ComponentTree/ComponentTreeState\.php$#', 'core:join', 'public:joinedWith,covers'],
	['#^Forms/Tracing/FormsTraceState\.php$#', 'core:join', 'public:joinedWith'],
	['#^Latte/Bridge/Tracing/TemplateTraceState\.php$#', 'core:join', 'public:joinedWith,joinedApart'],
	['#^Component/Tracing/AttachmentTraceState\.php$#', 'core:join', 'public:joinedWith,covers'],
	['#^NetteTracing/ComponentTree/ComponentTreeTraceHooks\.php$#', 'hooks:tree', 'public'],
	['#^NetteTracing/ComponentTree/ComponentTreeModel\.php$#', 'hooks:tree', 'public'],
	['#^NetteTracing/(NetteModel|SmartObjectEvents|SignalWiring|EventHandlerValues)\.php$#', 'hooks:nette', 'public'],
	['#^NetteTracing/Lifecycle\.php$#', 'lifecycle', 'public'],
	['#^NetteTracing/#', null, ''],
	['#^Forms/Tracing/TracedFormShapes\.php$#', 'forms-trace', 'public'],
	['#^Forms/Tracing/FormShapeProjection\.php$#', 'forms-trace:projection', 'public'],
	['#^Forms/Tracing/(FormsTraceHooks|FieldValues|CatalogContainerFactories|BodyPositions)\.php$#', 'hooks:forms', 'public'],
	['#^Forms/Tracing/#', null, ''],
	['#^Forms/Shapes/#', 'forms-select', 'public'],
	['#^Forms/Cache/#', 'store:forms', 'public'],
	['#^Forms/(Analyzer|Index|Graph|Inference)/#', 'forms-old', 'public'],
	['#^Forms/Component/(ContainerModel|ConstructorFormShapeResolver|ConstructedFormShapeResolver|FormOriginTracer|TraitAwareMethodLocator|BuilderChainDetector|ComponentConstructionLocator|LiteralNameResolver|ReturnShapeSupport)\.php$#', 'forms-old', 'public'],
	['#^Forms/#', 'forms-ext', 'public'],
	['#^Component/Tracing/TracedComponentChildren\.php$#', 'tree', 'public'],
	['#^Component/Tracing/AttachmentTracer\.php$#', 'attach', 'public'],
	['#^Component/Tracing/AttachmentTraceHooks\.php$#', 'hooks:attach', 'public'],
	['#^Component/Tracing/Events/#', 'events', 'public'],
	['#^Component/Tracing/#', 'component-ext', 'public'],
	['#^Component/Adds/#', 'adds', 'public'],
	['#^Component/ComponentAddsJudgementRule\.php$#', 'adds', 'public'],
	['#^Component/#', 'component-ext', 'public'],
	['#^Latte/Bridge/Tracing/RenderContextTracer\.php$#', 'latte-trace', 'public'],
	['#^Latte/Bridge/RenderFactsAssembler\.php$#', 'latte-trace', 'public'],
	['#^Latte/Bridge/Tracing/(LatteTraceHooks|TemplateEffects|TemplateRecognizer|TemplatePathResolver|TemplateClassSites)\.php$#', 'hooks:latte', 'public'],
	['#^Latte/Bridge/Tracing/ScopeValueTyper\.php$#', 'latte-values', 'public'],
	['#^Latte/Bridge/Tracing/AssignedValueTyper\.php$#', 'latte-typer', 'public'],
	['#^Latte/Bridge/Tracing/#', 'latte-trace', 'public'],
	['#^Latte/Bridge/Discovery/PreAnalysisIndexBuilder\.php$#', 'latte-prebuild', 'public'],
	['#^Latte/Bridge/Discovery/#', 'latte-discovery', 'public'],
	['#^Latte/Bridge/PhpFactsCache\.php$#', 'store:latte', 'public'],
	['#^Latte/Cache/#', 'store:latte', 'public'],
	['#^Latte/Bridge/#', 'latte-bridge', 'public'],
	['#^Latte/#', 'latte-compile', 'public'],
	['#^LatteForms/#', 'latte-forms', 'public'],
	['#^LatteComponent/#', 'latte-component', 'public'],
	['#^(Dic|DicTracing)/#', 'dic', 'public'],
	['#^Support/FileHashes\.php$#', 'store:hash', 'public'],
	['#^Support/#', 'support', 'public'],
	['#^Configuration/#', null, ''],
	['#.#', 'other', 'public'],
];

$parser = (new ParserFactory())->createForNewestSupportedVersion();
$finder = new NodeFinder();
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($lib . '/src', FilesystemIterator::SKIP_DOTS));
$patched = 0;
$methods = 0;
foreach ($files as $file) {
	$path = $file->getPathname();
	if (substr($path, -4) !== '.php') {
		continue;
	}

	$rel = substr($path, strlen($lib . '/src/'));
	$rule = null;
	foreach ($rules as $candidate) {
		if (preg_match($candidate[0], $rel) === 1) {
			$rule = $candidate;

			break;
		}
	}

	if ($rule === null || $rule[1] === null) {
		continue;
	}

	[, $region, $which] = $rule;
	$only = null;
	if (strncmp($which, 'public:', 7) === 0) {
		$only = explode(',', strtolower(substr($which, 7)));
		$which = 'public';
	}

	$code = file_get_contents($path);
	$ast = $parser->parse($code);
	$inserts = [];
	foreach ($finder->findInstanceOf($ast, Node\Stmt\ClassLike::class) as $class) {
		$className = $class->name === null ? 'anon' : $class->name->toString();
		foreach ($class->getMethods() as $method) {
			if ($method->stmts === null || $method->stmts === []) {
				continue;
			}

			if ($which === 'public' && !$method->isPublic()) {
				continue;
			}

			$name = $method->name->toString();
			if ($only !== null && !in_array(strtolower($name), $only, true)) {
				continue;
			}

			if (in_array(strtolower($name), ['__construct', '__destruct', '__clone', '__tostring'], true)) {
				continue;
			}

			$yields = $finder->findFirst($method->stmts, static fn (Node $n): bool => $n instanceof Node\Expr\Yield_ || $n instanceof Node\Expr\YieldFrom);
			if ($yields !== null) {
				continue;
			}

			$compact = $finder->findFirst($method->stmts, static fn (Node $n): bool => $n instanceof Node\Expr\FuncCall && $n->name instanceof Node\Name && in_array(strtolower($n->name->toString()), ['get_defined_vars', 'compact', 'func_get_args'], true));
			if ($compact !== null) {
				continue;
			}

			$first = $method->stmts[0];
			$pos = $first->getStartFilePos();
			$label = $region . '|' . $className . '::' . $name;
			$inserts[$pos] = '$__tp = \\OriPhpstan\\Nette\\Prof\\TP::in(' . var_export($label, true) . '); ';
			$methods++;
		}
	}

	if ($inserts === []) {
		continue;
	}

	krsort($inserts);
	foreach ($inserts as $pos => $text) {
		$code = substr($code, 0, $pos) . $text . substr($code, $pos);
	}

	file_put_contents($path, $code);
	$patched++;
}

echo "patched files: $patched, methods: $methods\n";
