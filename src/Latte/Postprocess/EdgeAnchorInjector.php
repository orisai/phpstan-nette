<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Postprocess;

use OriPhpstan\Nette\Latte\Compile\BlockMethodName;
use OriPhpstan\Nette\Latte\Includes\ArgTyper;
use OriPhpstan\Nette\Latte\Includes\DeclaredVarsResolver;
use OriPhpstan\Nette\Latte\Includes\EdgeScope;
use OriPhpstan\Nette\Latte\Includes\IncludeTarget;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\SiteScopeStore;
use OriPhpstan\Nette\Latte\Includes\TemplateContext;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayItem;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PHPStan\Parser\Parser;
use Throwable;
use function array_diff;
use function array_keys;
use function array_merge;
use function array_splice;
use function array_values;
use function count;
use function in_array;
use function is_string;
use function preg_match;
use function rtrim;
use function sort;
use function strcmp;
use function usort;
use const SORT_STRING;

final class EdgeAnchorInjector
{

	private const FILE_FORM_TAGS = ['include', 'embed', 'sandbox', 'import'];

	private const LAYOUT_TAGS = ['layout', 'extends'];

	private const PREPARE_METHOD = 'lattePrepare';

	private TemplateEdgeIndex $edgeIndex;

	private DeclaredVarsResolver $declaredVarsResolver;

	private LatteUniverse $universe;

	private ArgTyper $argTyper;

	private Parser $phpParser;

	private bool $includeIsolation;

	public function __construct(
		TemplateEdgeIndex $edgeIndex,
		LatteUniverse $universe,
		Parser $phpParser,
		bool $includeIsolation = false
	)
	{
		$this->edgeIndex = $edgeIndex;
		$this->declaredVarsResolver = new DeclaredVarsResolver($edgeIndex);
		$this->universe = $universe;
		$this->argTyper = new ArgTyper($edgeIndex->getAdapterAccessor(), $edgeIndex->getTemplateClassProperties());
		$this->phpParser = $phpParser;
		$this->includeIsolation = $includeIsolation;
	}

	/**
	 * Injects into every latteMain_ctx{i} clone an anchor statement per outgoing file-form, layout-chain and
	 * block-dispatch edge, right before the statement at the site's line.
	 *
	 * @param array<Stmt> $stmts
	 * @param list<TemplateContext> $contexts
	 */
	public function inject(array $stmts, string $relativePath, array $contexts): void
	{
		if ($relativePath === '') {
			return;
		}

		$sites = $this->edgeIndex->outgoingSites($relativePath);
		if ($sites === []) {
			return;
		}

		$class = MainMethodFinder::findClass($stmts);
		if ($class === null) {
			return; // @codeCoverageIgnore a compiled template declares a class
		}

		if ($contexts !== []) {
			usort(
				$contexts,
				static fn (TemplateContext $a, TemplateContext $b): int => strcmp(
					$a->canonicalHash(),
					$b->canonicalHash(),
				),
			);
		}

		$includerAbsolute = $this->absoluteFor($relativePath);
		$methodsByName = $this->collectMethodsByName($class);

		foreach ($class->stmts as $stmt) {
			if (!$stmt instanceof ClassMethod) {
				continue;
			}

			$index = $this->matchClone($stmt->name->toString());
			if ($index === null) {
				continue;
			}

			$context = $contexts[$index] ?? TemplateContext::root([]);

			$this->injectIntoMethod(
				$stmt,
				$relativePath,
				$includerAbsolute,
				$sites,
				$context->canonicalHash(),
				$context,
				$contexts,
				$methodsByName,
			);
		}
	}

	/**
	 * @return array<string, ClassMethod>
	 */
	private function collectMethodsByName(Class_ $class): array
	{
		$methods = [];
		foreach ($class->stmts as $stmt) {
			if ($stmt instanceof ClassMethod) {
				$methods[$stmt->name->toString()] = $stmt;
			}
		}

		return $methods;
	}

	private function matchClone(string $methodName): ?int
	{
		if ($methodName === 'latteMain') {
			return 0;
		}

		if (preg_match('~^latteMain_ctx(\d+)$~', $methodName, $m) === 1) {
			return (int) $m[1];
		}

		return null;
	}

	/**
	 * @param list<IncludeTarget> $sites
	 * @param list<TemplateContext> $allContexts
	 * @param array<string, ClassMethod> $methodsByName
	 */
	private function injectIntoMethod(
		ClassMethod $method,
		string $relativePath,
		string $includerAbsolute,
		array $sites,
		string $contextId,
		TemplateContext $context,
		array $allContexts,
		array $methodsByName
	): void
	{
		foreach ($sites as $site) {
			$anchor = $this->buildAnchor($site, $relativePath, $includerAbsolute, $contextId, $context, $methodsByName);
			if ($anchor === null) {
				continue;
			}

			if (in_array($site->getTag(), self::LAYOUT_TAGS, true)) {
				$this->insertAtEnd($method, $anchor);
			} elseif (
				!$this->tryInsertAtLine($method, $site->getLatteLine(), $anchor)
				&& $site->getKind() === IncludeTarget::KIND_STATIC_FILE
				&& $this->contextsAgreeOn(
					$this->capturedNames($site, $includerAbsolute, $context, $allContexts),
					$allContexts,
				)
			) {
				// The block method is shared by every clone, so the anchor goes there only when the contexts agree on the
				// recorded names; inserting at the method end instead could capture a variable after its reassignment.
				$this->insertIntoBlockMethod($methodsByName, $site->getLatteLine(), $anchor);
			}
		}
	}

	/**
	 * @param array<string, ClassMethod> $methodsByName
	 */
	private function buildAnchor(
		IncludeTarget $site,
		string $relativePath,
		string $includerAbsolute,
		string $contextId,
		TemplateContext $context,
		array $methodsByName
	): ?Expression
	{
		if ($site->getKind() === IncludeTarget::KIND_STATIC_BLOCK) {
			return $this->buildBlockAnchor(
				$site,
				$relativePath,
				$includerAbsolute,
				$contextId,
				$context,
				$methodsByName,
			);
		}

		if (
			!in_array($site->getTag(), self::FILE_FORM_TAGS, true)
			&& !in_array($site->getTag(), self::LAYOUT_TAGS, true)
		) {
			return null;
		}

		if ($site->getKind() !== IncludeTarget::KIND_STATIC_FILE || !$this->edgeIndex->targetExists($site)) {
			return null;
		}

		$manifest = $this->buildManifest($site, $includerAbsolute, $context);
		$argItems = $this->buildArgItems($site);

		if ($manifest === [] && $argItems === []) {
			return null;
		}

		return $this->makeAnchorExpression($relativePath, $site, $contextId, $manifest, $argItems);
	}

	/**
	 * @param array<string, ClassMethod> $methodsByName the methods of the class, a same-file target's with its final
	 *     params; a target not among them is dispatched by renderBlock()
	 */
	private function buildBlockAnchor(
		IncludeTarget $site,
		string $relativePath,
		string $includerAbsolute,
		string $contextId,
		TemplateContext $context,
		array $methodsByName
	): ?Expression
	{
		$calleeMethod = $methodsByName[BlockMethodName::of($site->getRawTarget())] ?? null;
		$ownParams = $calleeMethod !== null
			? $this->ownDefineParamsFor($includerAbsolute, $site->getRawTarget())
			: [];

		$manifest = $calleeMethod !== null
			? $this->buildSameFileBlockManifest($includerAbsolute, $context, $calleeMethod, $site->getRawTarget())
			: $this->buildImportedBlockManifest($context, $relativePath, $site->getRawTarget());
		$argItems = $this->buildBlockArgItems($site, $ownParams);

		if ($manifest === [] && $argItems === []) {
			return null;
		}

		return $this->makeAnchorExpression($relativePath, $site, $contextId, $manifest, $argItems);
	}

	/**
	 * @param list<string> $manifest
	 * @param list<ArrayItem> $argItems
	 */
	private function makeAnchorExpression(
		string $relativePath,
		IncludeTarget $site,
		string $contextId,
		array $manifest,
		array $argItems
	): Expression
	{
		$key = SiteScopeStore::key($relativePath, $site->getLatteLine(), $site->getRawTarget(), $contextId);

		$call = new StaticCall(
			new FullyQualified(Helpers::class),
			new Identifier('edgeScope'),
			[
				new Arg(new String_($key)),
				new Arg(new Array_($argItems)),
			],
			['startLine' => $site->getLatteLine(), 'endLine' => $site->getLatteLine()],
		);
		$call->setAttribute('latte.edgeManifest', $manifest);

		return new Expression($call, ['startLine' => $site->getLatteLine(), 'endLine' => $site->getLatteLine()]);
	}

	/**
	 * The caller variables a same-file block leaves untyped: the includer's context variables and top-level {var}
	 * locals, minus the callee's final params and its body {varType} names.
	 *
	 * @return list<string>
	 */
	private function buildSameFileBlockManifest(
		string $includerAbsolute,
		TemplateContext $context,
		ClassMethod $calleeMethod,
		string $blockName
	): array
	{
		$callerLocals = array_merge(
			$context->getVars(),
			$this->edgeIndex->factsFor($includerAbsolute)->getTopLevelVars(),
		);

		$declaredTarget = [];
		foreach ($calleeMethod->params as $param) {
			if ($param->var instanceof Variable && is_string($param->var->name)) {
				$declaredTarget[$param->var->name] = true;
			}
		}

		foreach (array_keys($this->declaredVarsResolver->forBlock($includerAbsolute, $blockName)) as $name) {
			$declaredTarget[$name] = true;
		}

		$manifest = array_values(array_diff(array_keys($callerLocals), array_keys($declaredTarget)));
		sort($manifest, SORT_STRING);

		return $manifest;
	}

	/**
	 * The context variables an imported or layout-slot block leaves untyped, without the body {varType} names of every
	 * reachable origin of the block; caller {var} locals never reach such a block.
	 *
	 * @return list<string>
	 */
	private function buildImportedBlockManifest(
		TemplateContext $context,
		string $relativePath,
		string $blockName
	): array
	{
		$declaredTarget = [];
		foreach ($this->edgeIndex->reachableBlockOrigins($relativePath)[$blockName] ?? [] as $originRel) {
			$originAbsolute = $this->absoluteFor($originRel);
			foreach (array_keys($this->declaredVarsResolver->forBlock($originAbsolute, $blockName)) as $name) {
				$declaredTarget[$name] = true;
			}
		}

		$manifest = array_values(array_diff(array_keys($context->getVars()), array_keys($declaredTarget)));
		sort($manifest, SORT_STRING);

		return $manifest;
	}

	/**
	 * @return array<int, array{string|null, string}>
	 */
	private function ownDefineParamsFor(string $absoluteFile, string $blockName): array
	{
		return $this->edgeIndex->declarationsFor($absoluteFile)->getDefineParams()[$blockName] ?? [];
	}

	/**
	 * The captured arguments of a block dispatch: only an untyped own param takes the captured type.
	 *
	 * @param array<int, array{string|null, string}> $ownParams
	 * @return list<ArrayItem>
	 */
	private function buildBlockArgItems(IncludeTarget $site, array $ownParams): array
	{
		$items = [];
		foreach ($this->argTyper->argSources($site) as $i => $exprSource) {
			$param = $ownParams[$i] ?? null;
			if ($param === null || $param[0] !== null) {
				continue;
			}

			$expr = $this->parseExpr($exprSource);
			if ($expr === null) {
				continue;
			}

			$items[] = new ArrayItem($expr, new String_($param[1]));
		}

		return $items;
	}

	/**
	 * @return list<string> the names the site provides, minus its explicit argument names and the names the target declares
	 */
	private function buildManifest(IncludeTarget $site, string $includerAbsolute, TemplateContext $context): array
	{
		$scope = EdgeScope::resolve(
			$site,
			EdgeScope::includerContext($site, $context, $this->edgeIndex->declarationsFor($includerAbsolute)),
			$this->argTyper,
			fn (): array => $this->edgeIndex->factsFor($includerAbsolute)->getTopLevelVars(),
			$this->includeIsolation,
		);

		// Arguments that may provide any name may also replace the includer's value of any.
		if ($scope['open']) {
			return [];
		}

		$declaredTarget = $this->declaredVarsResolver->forFile($this->absoluteFor($site->getResolvedPath()));

		$manifest = array_values(array_diff(
			array_keys($scope['vars']),
			array_keys($scope['namedKeys']),
			array_keys($declaredTarget),
		));
		sort($manifest, SORT_STRING);

		return $manifest;
	}

	/**
	 * @return list<ArrayItem>
	 */
	private function buildArgItems(IncludeTarget $site): array
	{
		$items = [];
		foreach ($this->argTyper->namedArgSources($site) as [$name, $exprSource]) {
			$expr = $this->parseExpr($exprSource);
			if ($expr === null) {
				continue;
			}

			$items[] = new ArrayItem($expr, new String_($name));
		}

		return $items;
	}

	/**
	 * @return Expr|null null for an argument the PHP parser cannot parse, such as leftover filter syntax
	 */
	private function parseExpr(string $source): ?Expr
	{
		try {
			$stmts = $this->phpParser->parseString('<?php ' . $source . ';');
		} catch (Throwable $e) {
			return null;
		}

		$first = $stmts[0] ?? null;

		return $first instanceof Expression ? $first->expr : null;
	}

	/**
	 * Inserts the anchor before the site's statement in a block method, never in a clone or in lattePrepare, whose
	 * statements borrow the head's last line.
	 *
	 * @param array<string, ClassMethod> $methodsByName
	 */
	private function insertIntoBlockMethod(array $methodsByName, int $line, Expression $anchor): void
	{
		foreach ($methodsByName as $name => $blockMethod) {
			if (
				$this->matchClone($name) === null
				&& $name !== self::PREPARE_METHOD
				&& $this->tryInsertAtLine($blockMethod, $line, $anchor)
			) {
				return;
			}
		}
	}

	/**
	 * @param list<TemplateContext> $allContexts
	 * @return list<string> the names a block anchor would record: the manifest, or with explicit arguments, which may
	 *     read any provided name, every name any context provides
	 */
	private function capturedNames(
		IncludeTarget $site,
		string $includerAbsolute,
		TemplateContext $context,
		array $allContexts
	): array
	{
		if ($this->argTyper->namedArgSources($site) === []) {
			return $this->buildManifest($site, $includerAbsolute, $context);
		}

		$names = [];
		foreach ($allContexts as $other) {
			foreach (array_keys($other->getVars()) as $name) {
				$names[$name] = true;
			}
		}

		return array_keys($names);
	}

	/**
	 * @param list<string> $names
	 * @param list<TemplateContext> $contexts
	 */
	private function contextsAgreeOn(array $names, array $contexts): bool
	{
		if (count($contexts) <= 1) {
			return true;
		}

		foreach ($names as $name) {
			$types = [];
			foreach ($contexts as $context) {
				$types[$context->getVars()[$name] ?? ''] = true;
			}

			if (count($types) !== 1) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Inserts the anchor before the statement starting at the line, at any nesting depth.
	 */
	private function tryInsertAtLine(ClassMethod $method, int $line, Expression $anchor): bool
	{
		$visitor = new class ($line, $anchor) extends NodeVisitorAbstract {

			private int $line;

			private Expression $anchor;

			private bool $inserted = false;

			public function __construct(int $line, Expression $anchor)
			{
				$this->line = $line;
				$this->anchor = $anchor;
			}

			public function wasInserted(): bool
			{
				return $this->inserted;
			}

			/**
			 * @return array<Stmt>|null
			 */
			public function leaveNode(Node $node)
			{
				if ($this->inserted || !$node instanceof Stmt || $node->getStartLine() !== $this->line) {
					return null;
				}

				$this->inserted = true;

				return [$this->anchor, $node];
			}

		};

		$traverser = new NodeTraverser();
		$traverser->addVisitor($visitor);

		/** @var array<Stmt> $stmts */
		$stmts = $traverser->traverse($method->stmts ?? []);
		$method->stmts = $stmts;

		return $visitor->wasInserted();
	}

	private function insertAtEnd(ClassMethod $method, Expression $anchor): void
	{
		$stmts = $method->stmts ?? [];
		for ($i = count($stmts) - 1; $i >= 0; $i--) {
			if ($stmts[$i] instanceof Return_) {
				array_splice($stmts, $i, 0, [$anchor]);
				$method->stmts = $stmts;

				return;
			}
		}

		$stmts[] = $anchor;
		$method->stmts = $stmts;
	}

	private function absoluteFor(?string $relativePath): string
	{
		if ($relativePath === null) {
			return ''; // @codeCoverageIgnore a site whose target exists has a resolved path
		}

		return rtrim($this->universe->projectRoot(), '/') . '/' . $relativePath;
	}

}
