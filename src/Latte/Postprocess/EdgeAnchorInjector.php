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
use OriPhpstan\Nette\Latte\Postprocess\Eliminator\BlockDispatchEliminator;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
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
use function array_diff;
use function array_keys;
use function array_merge;
use function array_splice;
use function array_values;
use function count;
use function in_array;
use function is_int;
use function is_string;
use function sort;
use const SORT_STRING;

final class EdgeAnchorInjector
{

	/** The arguments of an anchor as the compiled tag has them, which PHPStan types without analysing them twice. */
	public const ARGUMENTS = 'latte.edgeArguments';

	private const FILE_FORM_TAGS = ['include', 'embed', 'sandbox', 'import'];

	private const LAYOUT_TAGS = ['layout', 'extends'];

	private const PREPARE_METHOD = 'lattePrepare';

	private const MAIN_METHOD = 'latteMain';

	private TemplateEdgeIndex $edgeIndex;

	private DeclaredVarsResolver $declaredVarsResolver;

	private LatteUniverse $universe;

	private ArgTyper $argTyper;

	private bool $includeIsolation;

	public function __construct(
		TemplateEdgeIndex $edgeIndex,
		LatteUniverse $universe,
		bool $includeIsolation = false
	)
	{
		$this->edgeIndex = $edgeIndex;
		$this->declaredVarsResolver = new DeclaredVarsResolver($edgeIndex);
		$this->universe = $universe;
		$this->argTyper = new ArgTyper($edgeIndex->getAdapterAccessor(), $edgeIndex->getTemplateClassProperties());
		$this->includeIsolation = $includeIsolation;
	}

	/**
	 * Injects an anchor statement per outgoing file-form, layout-chain and block-dispatch edge, right before the statement
	 * the tag is compiled to, a layout's at the end of main().
	 *
	 * @param array<Stmt> $stmts
	 */
	public function inject(array $stmts, string $relativePath, ?TemplateContext $context): void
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

		$includerAbsolute = $this->absoluteFor($relativePath);
		$methodsByName = $this->collectMethodsByName($class);
		$main = $methodsByName[self::MAIN_METHOD] ?? null;
		if ($main === null) {
			return; // @codeCoverageIgnore a compiled template declares main()
		}

		$context ??= TemplateContext::root([]);
		$edges = CompiledEdges::of($methodsByName);
		foreach ($sites as $site) {
			if ($site->getKind() === IncludeTarget::KIND_STATIC_BLOCK) {
				$this->injectBlockAnchor(
					$edges,
					$main,
					$site,
					$relativePath,
					$includerAbsolute,
					$context,
					$methodsByName,
				);
			} elseif ($site->getKind() === IncludeTarget::KIND_STATIC_FILE && $this->edgeIndex->targetExists($site)) {
				$this->injectFileAnchor($edges, $main, $site, $relativePath, $includerAbsolute, $context);
			}
		}
	}

	private function injectFileAnchor(
		CompiledEdges $edges,
		ClassMethod $main,
		IncludeTarget $site,
		string $relativePath,
		string $includerAbsolute,
		TemplateContext $context
	): void
	{
		$isLayout = in_array($site->getTag(), self::LAYOUT_TAGS, true);
		if (!$isLayout && !in_array($site->getTag(), self::FILE_FORM_TAGS, true)) {
			return;
		}

		$edge = $isLayout ? null : $edges->takeFile($site);
		if (!$isLayout && $edge === null) {
			return;
		}

		$manifest = $this->buildManifest($site, $includerAbsolute, $context);
		$arguments = $edge === null ? $edges->analyzedArguments($site) : $edge['arguments'];
		if ($manifest === [] && $arguments === []) {
			return;
		}

		$anchor = $this->makeAnchorExpression($relativePath, $site, $manifest, $arguments);
		if ($edge === null) {
			$this->insertAtEnd($main, $anchor);
		} elseif ($edge['method']->name->toString() === self::PREPARE_METHOD) {
			// It gets no variables in the analysed template, main() starts with those it is run with
			$main->stmts = [$anchor, ...$main->stmts ?? []];
		} else {
			$this->insertBefore($edge['method'], $edge['statement'], $anchor);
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

	/**
	 * A block rendered in the body of another one is not captured.
	 *
	 * @param array<string, ClassMethod> $methodsByName the methods of the class, a same-file target's with its final
	 *     params; a target not among them is dispatched by renderBlock()
	 */
	private function injectBlockAnchor(
		CompiledEdges $edges,
		ClassMethod $main,
		IncludeTarget $site,
		string $relativePath,
		string $includerAbsolute,
		TemplateContext $context,
		array $methodsByName
	): void
	{
		$block = $site->getRawTarget();
		$edge = $edges->takeBlock($main, $site, BlockMethodName::of($block));
		if ($edge === null) {
			return;
		}

		$calleeMethod = $methodsByName[BlockMethodName::of($block)] ?? null;
		$manifest = $calleeMethod !== null
			? $this->buildSameFileBlockManifest($includerAbsolute, $context, $calleeMethod, $block)
			: $this->buildImportedBlockManifest($context, $relativePath, $block);
		$arguments = $calleeMethod !== null
			? $this->blockArguments($calleeMethod, $edge['args'], $this->ownDefineParamsFor($includerAbsolute, $block))
			: [];
		if ($manifest !== [] || $arguments !== []) {
			$this->insertBefore(
				$main,
				$edge['statement'],
				$this->makeAnchorExpression($relativePath, $site, $manifest, $arguments),
			);
		}
	}

	/**
	 * @param list<string> $manifest
	 * @param array<string, Expr> $arguments
	 */
	private function makeAnchorExpression(
		string $relativePath,
		IncludeTarget $site,
		array $manifest,
		array $arguments
	): Expression
	{
		$key = SiteScopeStore::key($relativePath, $site->getLatteLine(), $site->getRawTarget());

		$call = new StaticCall(
			new FullyQualified(Helpers::class),
			new Identifier('edgeScope'),
			[new Arg(new String_($key))],
			['startLine' => $site->getLatteLine(), 'endLine' => $site->getLatteLine()],
		);
		$call->setAttribute('latte.edgeManifest', $manifest);
		$call->setAttribute(self::ARGUMENTS, $arguments);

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
			if (
				$param->var instanceof Variable
				&& is_string($param->var->name)
				&& $param->getAttribute(BlockDispatchEliminator::HEAD_VARIABLE) !== true
			) {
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
	 * @param array<Node> $args
	 * @param array<int, array{string|null, string}> $ownParams
	 * @return array<string, Expr>
	 */
	private function blockArguments(ClassMethod $calleeMethod, array $args, array $ownParams): array
	{
		$arguments = [];
		foreach ($calleeMethod->params as $i => $param) {
			$position = $param->getAttribute(BlockDispatchEliminator::OWN_PARAM_POSITION);
			$ownParam = is_int($position) ? $ownParams[$position] ?? null : null;
			$arg = $args[$i] ?? null;
			if (
				$ownParam !== null
				&& $ownParam[0] === null
				&& $arg instanceof Arg
				&& !CompiledEdges::isUnpacked($arg->value)
			) {
				$arguments[$ownParam[1]] = CompiledEdges::copy($arg->value);
			}
		}

		return $arguments;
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

	private function insertBefore(ClassMethod $method, Stmt $statement, Expression $anchor): void
	{
		$traverser = new NodeTraverser();
		$traverser->addVisitor(new class ($statement, $anchor) extends NodeVisitorAbstract {

			private Stmt $statement;

			private Expression $anchor;

			public function __construct(Stmt $statement, Expression $anchor)
			{
				$this->statement = $statement;
				$this->anchor = $anchor;
			}

			/**
			 * @return array<Stmt>|null
			 */
			public function leaveNode(Node $node)
			{
				return $node === $this->statement ? [$this->anchor, $this->statement] : null;
			}

		});

		/** @var array<Stmt> $stmts */
		$stmts = $traverser->traverse($method->stmts ?? []);
		$method->stmts = $stmts;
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

		return $this->universe->absolutePath($relativePath);
	}

}
