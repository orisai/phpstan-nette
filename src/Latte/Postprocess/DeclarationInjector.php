<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Postprocess;

use OriPhpstan\Nette\Latte\Compile\BlockMethodName;
use OriPhpstan\Nette\Latte\Compile\Diagnostic;
use OriPhpstan\Nette\Latte\Declarations\Declarations;
use OriPhpstan\Nette\Latte\Declarations\PhpDocTypeQualifier;
use OriPhpstan\Nette\Latte\Declarations\TypeDescriptionUnion;
use OriPhpstan\Nette\Latte\Includes\ArgTyper;
use OriPhpstan\Nette\Latte\Includes\CapturedOverlay;
use OriPhpstan\Nette\Latte\Includes\DeclaredVarsResolver;
use OriPhpstan\Nette\Latte\Includes\EdgeScope;
use OriPhpstan\Nette\Latte\Includes\IncludeTarget;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\TemplateContext;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use OriPhpstan\Nette\Latte\Postprocess\Eliminator\BlockDispatchEliminator;
use OriPhpstan\Nette\Latte\Runtime\PathVariables;
use OriPhpstan\Nette\Latte\Version\ShapeFamily;
use PhpParser\Comment\Doc;
use PhpParser\Modifiers;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp\Coalesce;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\Stmt\PropertyProperty;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\PhpDocParser\Ast\Type\ArrayShapeNode;
use PHPStan\PhpDocParser\Ast\Type\ArrayTypeNode;
use PHPStan\PhpDocParser\Ast\Type\ConstTypeNode;
use PHPStan\PhpDocParser\Ast\Type\GenericTypeNode;
use PHPStan\PhpDocParser\Ast\Type\IdentifierTypeNode;
use PHPStan\PhpDocParser\Ast\Type\NullableTypeNode;
use PHPStan\PhpDocParser\Ast\Type\ObjectShapeNode;
use PHPStan\PhpDocParser\Ast\Type\TypeNode;
use PHPStan\PhpDocParser\Ast\Type\UnionTypeNode;
use function array_column;
use function array_count_values;
use function array_diff_key;
use function array_fill_keys;
use function array_filter;
use function array_intersect_key;
use function array_key_exists;
use function array_keys;
use function array_map;
use function array_merge;
use function array_pop;
use function array_shift;
use function array_splice;
use function array_values;
use function count;
use function end;
use function implode;
use function in_array;
use function is_string;
use function ksort;
use function ltrim;
use function reset;
use function sort;
use function sprintf;
use function strlen;
use function strpos;
use function strtolower;
use function substr;
use function usort;
use const SORT_STRING;

/**
 * @phpstan-import-type Entry from BlockEntryScopes
 */
final class DeclarationInjector
{

	/** Whether the type of a parameter is not written in the template. */
	public const INFERRED_TYPE = 'latte.inferredType';

	private const L_ARGS = "\u{29F}_args";

	private const THIS = 'this';

	/** What a tag of Latte 2 keeps its component in until it ends. */
	private const TAG_TEMPORARIES = ['_tmp', '_input', "\u{29F}_input", "\u{29F}_label"];

	private const HEAD_NOT_RUN = 'the head of the template assigns it, which Latte does not run for a template importing it or'
		. ' including its block';

	/**
	 * Template methods renamed so that no generated class overrides the parent's own.
	 */
	private const METHOD_RENAMES = [
		'main' => 'latteMain',
		'prepare' => 'lattePrepare',
	];

	private Parser $phpParser;

	private TemplateEdgeIndex $edgeIndex;

	private LatteUniverse $universe;

	private CapturedOverlay $capturedOverlay;

	private TypeDescriptionUnion $typeUnion;

	private ArgTyper $argTyper;

	private DeclaredVarsResolver $declaredVarsResolver;

	/** @var array<string, true> */
	private array $contextUnions = [];

	/** @var array<string, true> */
	private array $writtenTypes = [];

	/** Whether {define} and {parameters} take the types of a generic class, which Latte 2 fails to parse. */
	private bool $genericTagTypes = true;

	/** @var array<string, true> */
	private array $headVariables = [];

	/** @var array<string, true> */
	private array $tagTemporaries = [];

	/** @var array<string, true> the variables every place of the block has */
	private array $entryVariables = [];

	/** @var array{maybe: array<string, string>, late: array<string, string>, open: string|null} */
	private array $blockPathVariables = ['maybe' => [], 'late' => [], 'open' => null];

	/** @var array<string, string> why a block rendered without the head may lack each variable only the head surely gives */
	private array $headOnly = [];

	public function __construct(
		Parser $phpParser,
		TemplateEdgeIndex $edgeIndex,
		LatteUniverse $universe,
		CapturedOverlay $capturedOverlay,
		TypeDescriptionUnion $typeUnion
	)
	{
		$this->typeUnion = $typeUnion;
		$this->phpParser = $phpParser;
		$this->edgeIndex = $edgeIndex;
		$this->universe = $universe;
		$this->argTyper = new ArgTyper($edgeIndex->getAdapterAccessor(), $edgeIndex->getTemplateClassProperties());
		$this->capturedOverlay = $capturedOverlay;
		$this->declaredVarsResolver = new DeclaredVarsResolver($edgeIndex);
	}

	/**
	 * @param array<Stmt> $stmts
	 * @param array<string, TemplateContext> $blockContexts block name => the context of a block an
	 *   `{include block from file}` renders
	 * @return list<Diagnostic>
	 */
	public function inject(
		array $stmts,
		Declarations $declarations,
		ShapeFamily $family,
		?TemplateContext $context = null,
		string $relativePath = '',
		array $blockContexts = []
	): array
	{
		$class = (new NodeFinder())->findFirstInstanceOf($stmts, Class_::class);
		if ($class === null) {
			return []; // @codeCoverageIgnore a compiled template declares a class
		}

		$blockTags = WrittenBlockTags::read($class);
		$latte2Layout = $family->latteLine === ShapeFamily::LATTE_2;

		[$headerParams, $diagnostics] = $this->buildHeaderParams($declarations);
		$parameters = $declarations->getParameters();
		$this->writtenTypes = array_fill_keys(
			[
				...array_keys($declarations->getHeaderVarTypes()),
				...($latte2Layout ? [] : array_column($parameters ?? [], 1)),
			],
			true,
		);
		$this->genericTagTypes = !$latte2Layout;
		$parameterNames = $declarations->getParameterNames();

		$this->tagTemporaries = $latte2Layout ? $this->tagTemporaries($class) : [];

		$head = $latte2Layout ? null : $this->absorbPrepare($class, $parameters);

		foreach (['main', 'prepare'] as $methodName) {
			$method = $this->findMethod($class, $methodName);
			if ($method === null) {
				continue;
			}

			if ($latte2Layout) {
				if ($parameters !== null) {
					$this->dropParametersProlog($method, $parameters);
				} else {
					$this->dropParamsExtract($method);
				}
			}

			if ($context !== null) {
				// main() is typed by the context below.
				if ($methodName === 'prepare') {
					$this->applyNamedParams($method, $this->contextParams($context));
				}

				continue;
			}

			if ($methodName === 'main' && $parameters !== null) {
				$this->applyParameterList($method, $parameters);
			} elseif ($parameters === null) {
				$this->applyNamedParams($method, $headerParams);
			}
		}

		$head ??= $this->latte2Head($class);
		$scope = [
			...$this->blockScope($context, $headerParams, $parameterNames, $head, $declarations, $relativePath),
			$this->headOnly,
		];
		$blockScopes = [];
		foreach ($blockContexts as $blockName => $blockContext) {
			$blockScopes[BlockMethodName::of($blockName)] = [
				...$this->blockScope(
					$blockContext,
					$headerParams,
					$parameterNames,
					$head,
					$declarations,
					$relativePath,
				),
				$this->headOnly,
			];
		}

		$headless = $this->headVariables === [] ? [] : $this->renderedWithoutHead($class, $relativePath);
		$defineMethodMap = $this->buildDefineMethodMap($declarations->getDefineParams());
		$entries = $this->blockEntries($class, $defineMethodMap, $relativePath);
		foreach ($class->getMethods() as $method) {
			if ($this->isBlockMethod($method)) {
				$this->dropBlockProlog($method);
			}
		}

		$isAnyAssigned = false;
		foreach ($entries as $entry) {
			$isAnyAssigned = $isAnyAssigned || $entry['certain'] !== [] || $entry['maybe'] !== [];
		}

		$needed = $isAnyAssigned ? $this->neededVariables($class) : [];
		$fixed = $isAnyAssigned || ($entries !== [] && $this->headVariables !== [])
			? $this->fixedTypes($class, $headerParams, $declarations, $relativePath)
			: [];
		$embedded = [];
		foreach (BlockEntryScopes::embedLayers($class) as $methods) {
			$embedded += array_fill_keys($methods, true);
		}

		$openLayout = $entries === [] ? null : $this->openLayoutReason($relativePath);
		$blockNameMap = $this->buildBlockNameMap($declarations->getDefineParams());
		foreach ($class->stmts as $stmt) {
			if (!$stmt instanceof ClassMethod || !$this->isBlockMethod($stmt)) {
				continue;
			}

			$methodName = $stmt->name->toString();
			$ownParams = $defineMethodMap[$methodName] ?? [];
			$blockName = $blockNameMap[$methodName] ?? null;
			[$blockParams, $this->blockPathVariables, $headOnly] = $blockScopes[$methodName] ?? $scope;
			if (isset($headless[$methodName])) {
				$this->blockPathVariables['maybe'] += $headOnly;
			}

			if ($openLayout !== null && !isset($embedded[$methodName])) {
				$this->blockPathVariables['open'] ??= $openLayout;
			}

			$assigned = array_diff_key(
				$entries[$methodName]['certain'] + $entries[$methodName]['maybe'],
				$this->tagTemporaries + ['iterations' => true],
			);
			$stmt->setAttribute(
				BlockDispatchEliminator::ENTRY_VARIABLES,
				array_keys(array_intersect_key($assigned, $needed[$methodName] ?? $assigned)),
			);
			$blockParams = $this->withEntryVariables(
				$blockParams,
				$entries[$methodName],
				$needed[$methodName] ?? null,
				$fixed,
			);
			$this->applyBlockParams($stmt, $blockParams, $ownParams, $blockName, $relativePath);
		}

		$blockTags->restore($class);

		$this->applyDeclaredScope($class, $declarations, $relativePath);
		$this->renameOverridingMethods($class);

		if ($context !== null) {
			$main = $this->findMethod($class, self::METHOD_RENAMES['main']);
			if ($main !== null) {
				$this->applyContextParams(
					$main,
					$parameterNames === null ? $context : $context->restrictedTo($parameterNames),
				);
			}
		}

		return $diagnostics;
	}

	/**
	 * The parameters and the possibly undefined variables of the blocks a context reaches.
	 *
	 * @param array<int, array{string, string|null}> $headerParams
	 * @param array<string, true>|null $parameterNames
	 * @param list<Stmt> $head
	 * @return array{array<int, array{string, string|null}>, array{maybe: array<string, string>, late: array<string, string>, open: string|null}}
	 */
	private function blockScope(
		?TemplateContext $context,
		array $headerParams,
		?array $parameterNames,
		array $head,
		Declarations $declarations,
		string $relativePath
	): array
	{
		$params = $headerParams;
		$this->blockPathVariables = ['maybe' => [], 'late' => [], 'open' => null];
		if ($context !== null) {
			$params = $this->contextParams($context);
			$this->blockPathVariables = [
				'maybe' => $context->getMaybe(),
				'late' => $context->getLate(),
				'open' => $context->getOpen(),
			];
		}

		if ($parameterNames !== null) {
			$params = $this->layoutBlockParams($relativePath, $parameterNames, $params);
		}

		$params = $this->withHeadVariables($params, $headerParams, $head, $declarations, $relativePath);

		return [$params, $this->blockPathVariables];
	}

	/**
	 * The variables of the blocks of a template declaring `{parameters}`, restricted to them where a layout extends it.
	 *
	 * @param array<string, true> $parameterNames
	 * @param array<int, array{string, string|null}> $headerParams
	 * @return array<int, array{string, string|null}>
	 */
	private function layoutBlockParams(string $relativePath, array $parameterNames, array $headerParams): array
	{
		foreach ($this->edgeIndex->outgoingSites($relativePath) as $site) {
			if (EdgeScope::isLayoutTag($site->getTag()) && $site->getKind() === IncludeTarget::KIND_STATIC_FILE) {
				$this->blockPathVariables = [
					'maybe' => array_intersect_key($this->blockPathVariables['maybe'], $parameterNames),
					'late' => array_intersect_key($this->blockPathVariables['late'], $parameterNames),
					'open' => null,
				];

				return array_values(array_filter(
					$headerParams,
					static fn (array $param): bool => isset($parameterNames[$param[0]]),
				));
			}
		}

		$layouts = $this->edgeIndex->autoLayoutAncestors($relativePath);
		if ($layouts !== []) {
			foreach ($headerParams as [$name]) {
				if (!isset($parameterNames[$name])) {
					$this->blockPathVariables['maybe'][$name] ??= sprintf(
						"the layout '%s' extends this template on some renders, and then its blocks get only the {parameters}",
						$layouts[0],
					);
				}
			}
		}

		return $headerParams;
	}

	private function applyContextParams(ClassMethod $method, TemplateContext $context): void
	{
		$headerParams = [];
		$maybe = [];
		foreach ($context->getVars() as $name => $type) {
			$reason = $context->getMaybe()[$name] ?? null;
			if ($reason !== null) {
				$maybe[$name] = [$type, $reason];

				continue;
			}

			$headerParams[] = [$name, $type];
			if (isset($context->getJoined()[$name])) {
				$this->contextUnions[$type] = true;
			}
		}

		[$params, $docLines] = $this->buildParamsAndDocs($headerParams);
		if ($this->returnsArray($method)) {
			$docLines[] = ' * @return array{}';
		}

		$method->params = $params;
		$this->setParamDoc($method, $docLines);
		self::prependPathPrologue($method, $maybe, $context->getLate(), $context->getOpen());
	}

	/**
	 * Prepends the variables PHP assigns on some paths only as one extract() of an array with an optional key per
	 * variable the method names, and a marker array of why each may be undefined, which PathVariableRule reports.
	 *
	 * @param array<string, array{string, string}> $maybe name => type, reason
	 * @param array<string, string> $late
	 */
	private static function prependPathPrologue(ClassMethod $method, array $maybe, array $late, ?string $open): void
	{
		if ($method->stmts === null) {
			return; // @codeCoverageIgnore the methods of a compiled template have bodies
		}

		$read = self::readVariables($method);
		if ($read !== null) {
			$maybe = array_intersect_key($maybe, $read);
			$late = array_intersect_key($late, $read);
		}

		if ($maybe === [] && $late === [] && $open === null) {
			return;
		}

		$lines = ['startLine' => $method->getStartLine(), 'endLine' => $method->getStartLine()];
		$reasons = [];
		foreach ($maybe as $name => [, $reason]) {
			$reasons[PathVariables::MAYBE_PREFIX . $name] = $reason;
		}

		foreach ($late as $name => $reason) {
			$reasons[PathVariables::LATE_PREFIX . $name] = $reason;
		}

		if ($open !== null) {
			$reasons[PathVariables::OPEN_KEY] = $open;
		}

		$prologue = [];
		$args = [];
		foreach ($reasons as $marker => $reason) {
			$prologue[] = new Expression(
				new Assign(new Variable($marker, $lines), new String_($reason, $lines), $lines),
				$lines,
			);
			$args[] = new Arg(new Variable($marker, $lines), false, false, $lines);
		}

		$prologue[] = new Expression(
			new StaticCall(new FullyQualified(PathVariables::class), new Identifier('mark'), $args, $lines),
			$lines,
		);

		if ($maybe !== []) {
			$shape = [];
			foreach ($maybe as $name => [$type]) {
				$shape[] = $name . '?: ' . (strpos($type, ':') === false ? $type : '(' . $type . ')');
			}

			$values = new Variable(PathVariables::VALUES, $lines);
			$prologue[] = new Expression(
				new Assign(
					$values,
					new StaticCall(new FullyQualified(PathVariables::class), new Identifier('values'), [], $lines),
					$lines,
				),
				$lines + ['comments' => [new Doc(
					'/** @phpstan-var array{' . implode(', ', $shape) . '} $' . PathVariables::VALUES . ' */',
				)]],
			);
			$extract = new FuncCall(
				new FullyQualified('extract'),
				[new Arg(new Variable(PathVariables::VALUES, $lines), false, false, $lines)],
				$lines,
			);
			$extract->setAttribute(ImplicitBindingPruner::PATH_VARIABLES_ATTRIBUTE, true);
			$prologue[] = new Expression($extract, $lines);
		}

		$method->stmts = array_merge($prologue, $method->stmts);
	}

	/**
	 * @return array<string, true>|null the variables the method body names, null when it names one dynamically
	 */
	private static function readVariables(ClassMethod $method): ?array
	{
		$read = [];
		foreach ((new NodeFinder())->find(
			$method->stmts ?? [],
			static fn (Node $node): bool => $node instanceof Variable
				|| ($node instanceof FuncCall && $node->name instanceof Name && in_array(
					strtolower($node->name->toString()),
					['compact', 'extract'],
					true,
				)),
		) as $node) {
			if (!$node instanceof Variable) {
				return null;
			}

			if (!is_string($node->name)) {
				return null;
			}

			$read[$node->name] = true;
		}

		return $read;
	}

	/**
	 * Moves the head statements Latte 3 compiles into prepare() in front of main()'s body, the Latte 2 layout.
	 *
	 * @param array<int, array{string|null, string, string|null, int}>|null $parameters
	 * @return list<Stmt> the head
	 */
	private function absorbPrepare(Class_ $class, ?array $parameters): array
	{
		$main = $this->findMethod($class, 'main');
		if ($main === null || $main->stmts === null) {
			return []; // @codeCoverageIgnore a compiled template declares main() with a body
		}

		$main->params = [];
		$this->dropParamsExtract($main);
		$this->dropLArgsUnset($main);
		if (isset($main->stmts[0]) && $this->isSnippetGuard($main->stmts[0])) {
			array_shift($main->stmts);
		}

		$prepare = $this->findMethod($class, 'prepare');
		if ($prepare === null) {
			return []; // @codeCoverageIgnore a Latte 3 template declares prepare()
		}

		if ($parameters !== null) {
			$this->dropParametersProlog($prepare, $parameters);
		} else {
			$this->dropParamsExtract($prepare);
		}

		$this->dropLArgsUnset($prepare);
		$head = $prepare->stmts ?? [];
		$last = end($head);
		if ($last instanceof Return_ && $this->isGetDefinedVarsCall($last->expr)) {
			array_pop($head);
		}

		$main->stmts = array_merge($head, $main->stmts ?? []);
		$class->stmts = array_values(array_filter(
			$class->stmts,
			static fn (Stmt $stmt): bool => $stmt !== $prepare,
		));

		return array_values($head);
	}

	/**
	 * The statements of Latte 2's main() ahead of its extends guard, the head whose variables a layout's render hands
	 * the blocks.
	 *
	 * @return list<Stmt>
	 */
	private function latte2Head(Class_ $class): array
	{
		$main = $this->findMethod($class, 'main');
		$head = [];
		foreach ($main->stmts ?? [] as $stmt) {
			if (
				$stmt instanceof If_
				&& $stmt->cond instanceof MethodCall
				&& $stmt->cond->name instanceof Identifier
				&& $stmt->cond->name->toString() === 'getParentName'
			) {
				return $head;
			}

			$head[] = $stmt;
		}

		return [];
	}

	/**
	 * The block variables with those the head assigns unconditionally, which Latte hands every block, typed as an
	 * extender's head is passed to its layout; a declared variable keeps its declaration.
	 *
	 * @param array<int, array{string, string|null}> $blockParams
	 * @param array<int, array{string, string|null}> $declaredParams
	 * @param list<Stmt> $head
	 * @return array<int, array{string, string|null}>
	 */
	private function withHeadVariables(
		array $blockParams,
		array $declaredParams,
		array $head,
		Declarations $declarations,
		string $relativePath
	): array
	{
		$declared = [];
		foreach ($declaredParams as [$name]) {
			$declared[$name] = true;
		}

		$typed = [];
		foreach ($declarations->getTypedVars() as [$name, $type]) {
			$typed[$name] = $type;
		}

		$absolute = $this->absoluteFor($relativePath);
		$topLevel = $relativePath !== '' && $this->universe->contains($absolute)
			? $this->edgeIndex->factsFor($absolute)->getTopLevelVars()
			: [];

		$assigned = [];
		foreach ($head as $stmt) {
			$assign = $this->matchVarAssign($stmt);
			if ($assign === null || !$assign->var instanceof Variable || !is_string($assign->var->name)) {
				continue;
			}

			$name = $assign->var->name;
			if ($name !== self::THIS && !isset($declared[$name]) && !isset($this->tagTemporaries[$name])) {
				$assigned[$name] = $typed[$name] ?? $topLevel[$name] ?? 'mixed';
			}
		}

		$this->headVariables = [];
		$this->headOnly = [];
		if ($assigned === []) {
			return $blockParams;
		}

		$params = [];
		$given = [];
		foreach ($blockParams as $param) {
			$given[$param[0]] = true;
			if (!isset($assigned[$param[0]])) {
				$params[] = $param;
			}
		}

		foreach ($assigned as $name => $type) {
			$this->headVariables[$name] = true;
			$params[] = [$name, $type];
			$reason = isset($given[$name]) ? $this->blockPathVariables['maybe'][$name] ?? null : self::HEAD_NOT_RUN;
			if ($reason !== null) {
				$this->headOnly[$name] = $reason;
			}

			unset($this->blockPathVariables['maybe'][$name], $this->blockPathVariables['late'][$name]);
		}

		return $params;
	}

	private function openLayoutReason(string $relativePath): ?string
	{
		$reason = $this->edgeIndex->openLayout($relativePath);

		return $reason === null
			? null
			: $reason . '; the layout may render the block with variables of its own';
	}

	/**
	 * The variables the template assigns before the place of each of its blocks.
	 *
	 * @param array<string, array<int, array{string|null, string}>> $defineParams
	 * @return array<string, Entry>
	 */
	private function blockEntries(Class_ $class, array $defineParams, string $relativePath): array
	{
		$hasBlock = false;
		foreach ($class->getMethods() as $method) {
			$hasBlock = $hasBlock || $this->isBlockMethod($method);
		}

		if (!$hasBlock) {
			return [];
		}

		$ownParams = [];
		foreach ($defineParams as $methodName => $params) {
			$ownParams[$methodName] = array_column($params, 1);
		}

		$isMainRun = true;
		$layouts = [];
		foreach ($this->edgeIndex->outgoingSites($relativePath) as $site) {
			if (EdgeScope::isLayoutTag($site->getTag())) {
				$layout = $site->getKind() === IncludeTarget::KIND_STATIC_FILE ? $site->getResolvedPath() : null;
				$isMainRun = $layout === null ? null : false;
				$layouts[] = $layout;
			}
		}

		$auto = $this->edgeIndex->autoLayoutAncestors($relativePath);
		if ($auto !== [] || ($isMainRun === true && $this->edgeIndex->openLayout($relativePath) !== null)) {
			$isMainRun = null;
			$layouts = [...$layouts, ...$auto];
		}

		$elsewhere = [];
		foreach ($layouts as $layout) {
			$blocks = $layout === null ? [] : $this->edgeIndex->fileBlockOrigins($layout)['origins'];
			foreach ($blocks as $block => $_) {
				$elsewhere[] = BlockMethodName::of(sprintf('%s', $block));
			}
		}

		return BlockEntryScopes::of(
			$class,
			$this->findMethod($class, 'main')->stmts ?? [],
			$ownParams,
			$isMainRun,
			[...$elsewhere, ...$this->renderedByOthers($relativePath)],
		);
	}

	/**
	 * The methods of the blocks a template importing the file, or including one of its blocks, renders.
	 *
	 * @return list<string>
	 */
	private function renderedByOthers(string $relativePath): array
	{
		$methods = [];
		foreach ($this->edgeIndex->incomingEdges($relativePath) as $edge) {
			$site = $edge['site'];
			if ($site->getBlock() !== null) {
				$methods[] = BlockMethodName::of($site->getBlock());
			} elseif ($site->getTag() === 'import') {
				foreach ($this->edgeIndex->outgoingSites($edge['includer']) as $rendered) {
					if ($rendered->getKind() === IncludeTarget::KIND_STATIC_BLOCK) {
						$methods[] = BlockMethodName::of($rendered->getRawTarget());
					}
				}
			}
		}

		return $methods;
	}

	/**
	 * The blocks another template renders, with those they render in turn: Latte runs no head for them.
	 *
	 * @return array<string, true> by the method
	 */
	private function renderedWithoutHead(Class_ $class, string $relativePath): array
	{
		$found = [];
		$queue = $this->renderedByOthers($relativePath);
		while ($queue !== []) {
			$name = array_pop($queue);
			$method = isset($found[$name]) ? null : $this->findMethod($class, $name);
			if ($method === null) {
				continue;
			}

			$found[$name] = true;
			$queue = [...$queue, ...BlockEntryScopes::renderedIn($method->stmts ?? [])];
		}

		return $found;
	}

	/**
	 * The variables each block names, or a block it renders does, so has to be handed.
	 *
	 * @return array<string, array<string, true>|null> by the method, null where it names one dynamically
	 */
	private function neededVariables(Class_ $class): array
	{
		$needed = [];
		$rendered = [];
		foreach ($class->getMethods() as $method) {
			$name = $method->name->toString();
			$read = self::readVariables($method);
			$needed[$name] = $read === null
				? null
				: array_intersect_key($read, ImplicitBindingPruner::readOnEntry($method->stmts ?? [], $read));
			$rendered[$name] = BlockEntryScopes::renderedIn($method->stmts ?? []);
		}

		do {
			$grown = false;
			foreach ($rendered as $name => $blocks) {
				foreach ($blocks as $block) {
					if ($needed[$name] === null || !array_key_exists($block, $needed)) {
						continue;
					}

					$all = $needed[$block] === null ? null : $needed[$name] + $needed[$block];
					if ($all !== $needed[$name]) {
						$needed[$name] = $all;
						$grown = true;
					}
				}
			}
		} while ($grown);

		return $needed;
	}

	/**
	 * The temporaries the tags of the template write; the name is the author's where no tag does.
	 *
	 * @return array<string, true>
	 */
	private function tagTemporaries(Class_ $class): array
	{
		$isGlobal = static fn (Node $node): bool => $node instanceof PropertyFetch
			&& $node->name instanceof Identifier
			&& $node->name->toString() === 'global';
		$finder = new NodeFinder();
		$temporaries = [];
		foreach ($finder->findInstanceOf($class->stmts, Assign::class) as $assign) {
			if (
				$assign->var instanceof Variable
				&& in_array($assign->var->name, self::TAG_TEMPORARIES, true)
				&& $finder->findFirst($assign->expr, $isGlobal) !== null
			) {
				$temporaries[$assign->var->name] = true;
			}
		}

		return $temporaries;
	}

	/**
	 * The type of each variable the template assigns that holds at every block: declared, or of its only assignment;
	 * null for another one.
	 *
	 * @param array<int, array{string, string|null}> $declaredParams
	 * @return array<string, string|null>
	 */
	private function fixedTypes(
		Class_ $class,
		array $declaredParams,
		Declarations $declarations,
		string $relativePath
	): array
	{
		$assigned = array_count_values(BlockEntryScopes::namesIn($class->stmts));
		$absolute = $this->absoluteFor($relativePath);
		$topLevel = $relativePath !== '' && $this->universe->contains($absolute)
			? $this->edgeIndex->factsFor($absolute)->getTopLevelVars()
			: [];
		$types = [];
		foreach ($assigned as $name => $count) {
			$types[$name] = $count === 1 ? $topLevel[$name] ?? null : null;
		}

		foreach ($declarations->getTypedVars() as [$name, $type]) {
			$types[$name] = $type;
		}

		// An include of a block may give the name a value of another type.
		foreach ($types === [] ? [] : BlockEntryScopes::argumentsIn($class->stmts) as $name) {
			if (array_key_exists($name, $types)) {
				$types[$name] = null;
			}
		}

		foreach ($declaredParams as [$name, $type]) {
			$types[$name] = $type;
		}

		return $types;
	}

	/**
	 * The block variables with those the template assigns before the place of the block.
	 *
	 * @param array<int, array{string, string|null}> $blockParams
	 * @param Entry $entry
	 * @param array<string, true>|null $needed
	 * @param array<string, string|null> $types
	 * @return array<int, array{string, string|null}>
	 */
	private function withEntryVariables(array $blockParams, array $entry, ?array $needed, array $types): array
	{
		$this->entryVariables = [];
		$params = [];
		$passed = [];
		$assigned = array_diff_key($entry['certain'] + $entry['maybe'], $this->tagTemporaries);
		foreach ($blockParams as [$name, $type]) {
			$passed[$name] = true;
			$isAssigned = isset($this->headVariables[$name])
				|| (isset($assigned[$name]) && array_key_exists($name, $types));
			$params[] = [$name, $isAssigned ? $types[$name] ?? 'mixed' : $type];
			if (isset($entry['certain'][$name])) {
				$this->entryVariables[$name] = true;
				unset($this->blockPathVariables['maybe'][$name]);
			}
		}

		foreach ($assigned as $name => $_) {
			if ($name === self::THIS || isset($passed[$name]) || ($needed !== null && !isset($needed[$name]))) {
				continue;
			}

			unset($this->blockPathVariables['late'][$name]);
			if (isset($entry['arguments'][$name])) {
				// extraBlockArgTypes() makes it a parameter, typed by the arguments.
				continue;
			}

			if (isset($entry['certain'][$name])) {
				$this->entryVariables[$name] = true;
				$params[] = [$name, $types[$name] ?? 'mixed'];
			} else {
				$this->blockPathVariables['maybe'][$name] = 'the template assigns it on some ways to the block only';
				$params[] = [$name, $types[$name] ?? 'mixed'];
			}
		}

		return $params;
	}

	private function dropLArgsUnset(ClassMethod $method): void
	{
		if (isset($method->stmts[0]) && $method->stmts[0] instanceof Unset_ && $this->targetsLArgs($method->stmts[0])) {
			array_shift($method->stmts);
		}
	}

	private function isSnippetGuard(Stmt $stmt): bool
	{
		if (
			!$stmt instanceof If_
			|| $stmt->else !== null
			|| $stmt->elseifs !== []
			|| count($stmt->stmts) !== 1
			|| !$stmt->stmts[0] instanceof Return_
			|| $stmt->stmts[0]->expr !== null
		) {
			return false;
		}

		$cond = $stmt->cond;

		return ($cond instanceof MethodCall || $cond instanceof NullsafeMethodCall)
			&& $cond->name instanceof Identifier
			&& $cond->name->toString() === 'renderSnippets';
	}

	private function isGetDefinedVarsCall(?Expr $expr): bool
	{
		return $expr instanceof FuncCall
			&& $expr->name instanceof Name
			&& $expr->name->toString() === 'get_defined_vars'
			&& $expr->args === [];
	}

	private function returnsArray(ClassMethod $method): bool
	{
		return $method->returnType instanceof Identifier && $method->returnType->toLowerString() === 'array';
	}

	/**
	 * @return array<int, array{string, string|null}>
	 */
	private function contextParams(TemplateContext $context): array
	{
		$params = [];
		foreach ($context->getVars() as $name => $type) {
			$params[] = [$name, $type];
			if (isset($context->getJoined()[$name])) {
				$this->contextUnions[$type] = true;
			}
		}

		return $params;
	}

	/**
	 * @param list<string> $types
	 */
	public static function flatUnion(array $types): string
	{
		sort($types);
		$members = [];
		foreach ($types as $type) {
			$node = PhpDocTypeQualifier::parse($type);
			if ($node === null) {
				return implode('|', array_map(static fn (string $type): string => '(' . $type . ')', $types));
			}

			foreach (self::unionMembers($node) as $member) {
				$members[self::memberKey($member)] = $member;
			}
		}

		if (isset($members['mixed'])) {
			return 'mixed';
		}

		ksort($members, SORT_STRING);
		if (count($members) === 1) {
			return (string) reset($members);
		}

		return implode('|', array_map(
			static fn (TypeNode $member): string => $member instanceof IdentifierTypeNode
				|| $member instanceof GenericTypeNode
				|| $member instanceof ArrayTypeNode
				|| $member instanceof ArrayShapeNode
				|| $member instanceof ObjectShapeNode
				|| $member instanceof ConstTypeNode
					? (string) $member
					: '(' . $member . ')',
			$members,
		));
	}

	/**
	 * @return list<TypeNode>
	 */
	private static function unionMembers(TypeNode $node): array
	{
		if ($node instanceof NullableTypeNode) {
			return array_merge(self::unionMembers($node->type), [new IdentifierTypeNode('null')]);
		}

		if (!$node instanceof UnionTypeNode) {
			return [$node];
		}

		$members = [];
		foreach ($node->types as $type) {
			$members = array_merge($members, self::unionMembers($type));
		}

		return $members;
	}

	private static function memberKey(TypeNode $node): string
	{
		if ($node instanceof IdentifierTypeNode) {
			return strtolower(ltrim($node->name, '\\'));
		}

		if ($node instanceof ArrayTypeNode) {
			return 'array<' . self::memberKey($node->type) . '>';
		}

		if ($node instanceof GenericTypeNode) {
			return self::memberKey($node->type) . '<' . implode(',', array_map(
				static fn (TypeNode $type): string => self::memberKey($type),
				$node->genericTypes,
			)) . '>';
		}

		return (string) $node;
	}

	private function renameOverridingMethods(Class_ $class): void
	{
		$main = $this->findMethod($class, 'main');
		if ($main !== null) {
			$main->name = new Identifier(self::METHOD_RENAMES['main']);
			// A renamed main() has no parent signature to excuse its native `: array` from missingType.iterableValue, and
			// PrologEliminator reduces its return to `return [];`, so `array{}` is exact.
			if ($this->returnsArray($main)) {
				$this->appendDocLine($main, ' * @return array{}');
			}
		}

		$prepare = $this->findMethod($class, 'prepare');
		if ($prepare !== null) {
			$prepare->name = new Identifier(self::METHOD_RENAMES['prepare']);
		}
	}

	private function appendDocLine(ClassMethod $method, string $line): void
	{
		$existing = $method->getDocComment();
		if ($existing === null) {
			$method->setDocComment(new Doc("/**\n{$line}\n */"));

			return;
		}

		$closing = "\n */";
		$text = $existing->getText();
		$method->setDocComment(new Doc(substr($text, 0, -strlen($closing)) . "\n{$line}{$closing}"));
	}

	/**
	 * @return array{array<int, array{string, string|null}>, list<Diagnostic>}
	 */
	private function buildHeaderParams(Declarations $declarations): array
	{
		$names = [];
		/** @var array<string, string|null> $types */
		$types = [];
		$diagnostics = [];

		$templateTypeClass = $declarations->getTemplateTypeClass();
		if ($templateTypeClass !== null) {
			$properties = $this->edgeIndex->getTemplateClassProperties()->of($templateTypeClass);
			if ($properties !== null) {
				foreach ($properties as $name => $type) {
					$names[] = $name;
					$types[$name] = $type;
				}
			} else {
				$diagnostics[] = new Diagnostic(
					'orisai.nette.latte.unknownType',
					"Unknown template type class $templateTypeClass.",
					$declarations->getTemplateTypeLine() ?? 1,
				);
			}
		}

		foreach ($declarations->getHeaderVarTypes() as $name => $type) {
			if (!isset($types[$name])) {
				$names[] = $name;
			}

			$types[$name] = $type;
		}

		// A top-level {block} extracts $this->params and receives main()'s variables, so a {parameters} variable is
		// visible in it.
		foreach ($declarations->getParameters() ?? [] as [$type, $name]) {
			if (!isset($types[$name])) {
				$names[] = $name;
			}

			$types[$name] = $type ?? 'mixed';
		}

		$ordered = [];
		foreach ($names as $name) {
			$ordered[] = [$name, $types[$name]];
		}

		return [$ordered, $diagnostics];
	}

	/**
	 * @param array<string, array<int, array{string|null, string}>> $defineParams
	 * @return array<string, array<int, array{string|null, string}>>
	 */
	private function buildDefineMethodMap(array $defineParams): array
	{
		$map = [];
		foreach ($defineParams as $name => $params) {
			$map[BlockMethodName::of($name)] = $params;
		}

		return $map;
	}

	/**
	 * @param array<string, array<int, array{string|null, string}>> $defineParams
	 * @return array<string, string> block method name => {define} name
	 */
	private function buildBlockNameMap(array $defineParams): array
	{
		$map = [];
		foreach ($defineParams as $name => $params) {
			$map[BlockMethodName::of($name)] = $name;
		}

		return $map;
	}

	private function findMethod(Class_ $class, string $name): ?ClassMethod
	{
		foreach ($class->stmts as $stmt) {
			if ($stmt instanceof ClassMethod && $stmt->name->toString() === $name) {
				return $stmt;
			}
		}

		return null;
	}

	private function isBlockMethod(ClassMethod $method): bool
	{
		return count($method->params) === 1
			&& $method->params[0]->var instanceof Variable
			&& $method->params[0]->var->name === self::L_ARGS;
	}

	private function dropParamsExtract(ClassMethod $method): void
	{
		if ($method->stmts === null || !isset($method->stmts[0])) {
			return;
		}

		$stmt = $method->stmts[0];
		if (
			$stmt instanceof Expression
			&& $stmt->expr instanceof FuncCall
			&& $stmt->expr->name instanceof Name
			&& $stmt->expr->name->toString() === 'extract'
			&& count($stmt->expr->args) === 1
		) {
			array_shift($method->stmts);
		}
	}

	/**
	 * @param array<int, array{string|null, string, string|null, int}> $parameters
	 */
	private function dropParametersProlog(ClassMethod $method, array $parameters): void
	{
		if ($method->stmts === null) {
			return; // @codeCoverageIgnore the methods of a compiled template have bodies
		}

		$removed = 0;
		while (
			$removed < count($parameters)
			&& isset($method->stmts[0])
			&& $this->isNamedVarAssign($method->stmts[0], $parameters[$removed][1])
		) {
			array_shift($method->stmts);
			$removed++;
		}
	}

	private function isNamedVarAssign(Stmt $stmt, string $name): bool
	{
		return $stmt instanceof Expression
			&& $stmt->expr instanceof Assign
			&& $stmt->expr->var instanceof Variable
			&& $stmt->expr->var->name === $name;
	}

	private function dropBlockProlog(ClassMethod $method): void
	{
		if ($method->stmts === null) {
			return; // @codeCoverageIgnore the methods of a compiled template have bodies
		}

		$position = 0;
		foreach ($method->stmts as $stmt) {
			$position++;
			if ($stmt instanceof Unset_ && $this->targetsLArgs($stmt)) {
				array_splice($method->stmts, 0, $position);

				return;
			}
		}
	}

	private function targetsLArgs(Unset_ $stmt): bool
	{
		foreach ($stmt->vars as $var) {
			if ($var instanceof Variable && $var->name === self::L_ARGS) {
				return true;
			}
		}

		return false; // @codeCoverageIgnore the first unset of a compiled block is its prolog's of $ʟ_args
	}

	/**
	 * @param array<int, array{string, string|null}> $headerParams
	 */
	private function applyNamedParams(ClassMethod $method, array $headerParams): void
	{
		if ($headerParams === []) {
			return;
		}

		[$params, $docLines] = $this->buildParamsAndDocs($headerParams);
		$method->params = $params;
		$this->setParamDoc($method, $docLines);
	}

	/**
	 * @param array<int, array{string, string|null}> $headerParams
	 * @param array<int, array{string|null, string}> $ownParams
	 */
	private function applyBlockParams(
		ClassMethod $method,
		array $headerParams,
		array $ownParams,
		?string $blockName,
		string $relativePath
	): void
	{
		// A {define}'s own typed param wins over a header variable of the same name: two same-named params are a
		// non-ignorable error.
		$ownNames = [];
		foreach ($ownParams as [, $name]) {
			$ownNames[$name] = true;
		}

		$filteredHeaderParams = [];
		$headerNames = [];
		$maybe = [];
		foreach ($headerParams as $headerParam) {
			if (isset($ownNames[$headerParam[0]])) {
				continue;
			}

			$headerNames[$headerParam[0]] = true;
			$reason = $this->blockPathVariables['maybe'][$headerParam[0]] ?? null;
			if ($reason !== null && $headerParam[1] !== null) {
				$maybe[$headerParam[0]] = [$headerParam[1], $reason];

				continue;
			}

			$filteredHeaderParams[] = $headerParam;
		}

		[$params, $docLines] = $this->buildParamsAndDocs($filteredHeaderParams);
		foreach ($params as $param) {
			$name = $param->var instanceof Variable ? $param->var->name : null;
			if (is_string($name) && (isset($this->headVariables[$name]) || isset($this->entryVariables[$name]))) {
				$param->setAttribute(BlockDispatchEliminator::HEAD_VARIABLE, true);
			}
		}

		// A block-body {varType} wins over a captured or inferred type. factsFor() hashes any absolute path it is given,
		// so a path the universe never indexed must yield no facts instead.
		$absoluteFile = $this->absoluteFor($relativePath);
		$bodyVarTypes = $blockName !== null && $this->universe->contains($absoluteFile)
			? $this->declaredVarsResolver->forBlock($absoluteFile, $blockName)
			: [];

		$capturedTypes = $blockName !== null
			? $this->capturedBlockArgTypes($blockName, $relativePath, $bodyVarTypes)
			: [];

		$position = 0;
		foreach ($ownParams as [$type, $name]) {
			$param = new Param(new Variable($name));
			$param->setAttribute(BlockDispatchEliminator::OWN_PARAM_POSITION, $position++);
			$param->setAttribute(
				self::INFERRED_TYPE,
				$type === null ? !isset($bodyVarTypes[$name]) : !$this->genericTagTypes,
			);
			$params[] = $param;
			if ($type !== null) {
				$docLines[] = " * @param $type \$$name";
			} elseif (isset($bodyVarTypes[$name])) {
				$docLines[] = " * @param {$bodyVarTypes[$name]} \$$name";
			} elseif (isset($capturedTypes[$name])) {
				$docLines[] = " * @param {$capturedTypes[$name]} \$$name";
			}
		}

		// Latte binds named arguments beyond the declared ones only for a block with no own params.
		if ($blockName !== null && $ownParams === []) {
			$extraTypes = $this->extraBlockArgTypes($blockName, $relativePath);
			foreach ($extraTypes as $name => $type) {
				if (isset($headerNames[$name])) {
					continue;
				}

				$param = new Param(new Variable($name));
				$param->setAttribute(self::INFERRED_TYPE, !isset($bodyVarTypes[$name]));
				$params[] = $param;
				$docLines[] = ' * @param ' . ($bodyVarTypes[$name] ?? $type) . " \$$name";
			}
		}

		$method->params = $params;
		$this->setParamDoc($method, $docLines);
		$late = [];
		foreach ($this->blockPathVariables['late'] as $name => $reason) {
			if (!isset($headerNames[$name]) && !isset($ownNames[$name])) {
				$late[$name] = $reason;
			}
		}

		self::prependPathPrologue($method, $maybe, $late, $this->blockPathVariables['open']);
	}

	/**
	 * Types of the untyped own params of a block: per name, the union of the captures at every anchored dispatch site
	 * targeting it.
	 *
	 * @param array<string, string> $declaredNames the variables the block body declares by {varType}, never typed here
	 * @return array<string, string>
	 */
	private function capturedBlockArgTypes(string $blockName, string $relativePath, array $declaredNames = []): array
	{
		if ($relativePath === '') {
			return [];
		}

		$sites = [];
		foreach ($this->edgeIndex->outgoingSites($relativePath) as $site) {
			if ($site->getKind() === IncludeTarget::KIND_STATIC_BLOCK && $site->getRawTarget() === $blockName) {
				$sites[] = $site;
			}
		}

		if ($sites === []) {
			return [];
		}

		$includerAbsolute = $this->absoluteFor($relativePath);

		/** @var array<string, array<string, true>> $typesByName */
		$typesByName = [];
		foreach ($sites as $site) {
			$slice = $this->capturedOverlay->getSlice(
				$relativePath,
				$includerAbsolute,
				$site->getLatteLine(),
				$site->getRawTarget(),
				$declaredNames,
			);
			if ($slice === null) {
				continue;
			}

			foreach ($slice['args'] as $name => $type) {
				$typesByName[$name][$type] = true;
			}
		}

		$result = [];
		foreach ($typesByName as $name => $types) {
			$result[$name] = $this->typeUnion->ofKeys($types);
		}

		return $result;
	}

	/**
	 * Types of the explicit include arguments a param-less block receives through Latte's extract($ʟ_args), from every
	 * site targeting it in this file and in its includers.
	 *
	 * @return array<string, string>
	 */
	private function extraBlockArgTypes(string $blockName, string $relativePath): array
	{
		if ($relativePath === '') {
			return [];
		}

		$sites = $this->blockTargetSites($relativePath, $blockName);
		foreach ($this->edgeIndex->incomingEdges($relativePath) as $edge) {
			foreach ($this->blockTargetSites($edge['includer'], $blockName) as $site) {
				$sites[] = $site;
			}
		}

		if ($sites === []) {
			return [];
		}

		$rootContext = TemplateContext::root([]);

		/** @var array<string, array<string, true>> $typesByName */
		$typesByName = [];
		foreach ($sites as $site) {
			$typed = $this->argTyper->typeArgs($site, $rootContext);
			foreach ($typed['vars'] as $name => $type) {
				$typesByName[$name][$type] = true;
			}
		}

		$result = [];
		foreach ($typesByName as $name => $types) {
			$result[$name] = $this->typeUnion->ofKeys($types);
		}

		ksort($result, SORT_STRING);

		return $result;
	}

	/**
	 * @return list<IncludeTarget>
	 */
	private function blockTargetSites(string $relativePath, string $blockName): array
	{
		$sites = [];
		foreach ($this->edgeIndex->outgoingSites($relativePath) as $site) {
			if ($site->getKind() === IncludeTarget::KIND_STATIC_BLOCK && $site->getRawTarget() === $blockName) {
				$sites[] = $site;
			}
		}

		return $sites;
	}

	private function absoluteFor(string $relativePath): string
	{
		return $this->universe->absolutePath($relativePath);
	}

	/**
	 * @param array<int, array{string|null, string, string|null, int}> $parameters
	 */
	private function applyParameterList(ClassMethod $method, array $parameters): void
	{
		$params = [];
		$docLines = [];

		foreach ($parameters as [$type, $name, $defaultSource]) {
			if ($name === self::THIS) {
				continue;
			}

			$default = $defaultSource !== null ? $this->parseExpr($defaultSource) : null;
			$params[] = new Param(new Variable($name), $default);
			if ($type !== null) {
				$docLines[] = " * @param $type \$$name";
			}
		}

		$method->params = $params;
		$this->setParamDoc($method, $docLines);
	}

	/**
	 * @param array<int, array{string, string|null}> $headerParams
	 * @return array{array<int, Param>, array<int, string>}
	 */
	private function buildParamsAndDocs(array $headerParams): array
	{
		$params = [];
		$docLines = [];

		foreach ($headerParams as [$name, $type]) {
			// $this cannot be a declared parameter (a non-ignorable error), so {varType $this} is dropped.
			if ($name === self::THIS) {
				continue;
			}

			$param = new Param(new Variable($name));
			$param->setAttribute(self::INFERRED_TYPE, !isset($this->writtenTypes[$name]));
			$params[] = $param;
			if ($type !== null) {
				$docLines[] = ' * ' . (isset($this->contextUnions[$type]) ? '@phpstan-param' : '@param') . " $type \$$name";
			}
		}

		return [$params, $docLines];
	}

	/**
	 * @param array<int, string> $docLines
	 */
	private function setParamDoc(ClassMethod $method, array $docLines): void
	{
		if ($docLines === []) {
			$method->setAttribute('comments', []);

			return;
		}

		$method->setDocComment(new Doc("/**\n" . implode("\n", $docLines) . "\n */"));
	}

	private function parseExpr(string $source): Expr
	{
		$stmts = $this->phpParser->parseString('<?php ' . $source . ';');
		$first = $stmts[0] ?? null;
		if ($first instanceof Expression) {
			return $first->expr;
		}

		// @codeCoverageIgnoreStart the compiler accepted the default as an expression
		return new ConstFetch(new Name('null'));
		// @codeCoverageIgnoreEnd
	}

	private function applyDeclaredScope(Class_ $class, Declarations $declarations, string $relativePath): void
	{
		$plan = $this->buildPropPlan($declarations);

		$byVarLine = [];
		$byDefaultLine = [];
		$midFile = [];
		foreach ($plan as $entry) {
			if ($entry['kind'] === 'var') {
				$byVarLine[$entry['line'] . ':' . $entry['name']] = $entry;
			} elseif ($entry['kind'] === 'default') {
				$byDefaultLine[$entry['line']][$entry['name']] = $entry;
			} else {
				$midFile[] = $entry;
			}
		}

		$newProps = [];

		foreach ($class->stmts as $stmt) {
			if (!$stmt instanceof ClassMethod || $stmt->stmts === null) {
				continue;
			}

			$this->rewriteMethodBody($stmt, $byVarLine, $byDefaultLine, $newProps);
		}

		$main = $this->findMethod($class, 'main');
		foreach ($midFile as $entry) {
			$method = $this->blockDeclaring($class, $relativePath, $entry['name'], $entry['line']) ?? $main;
			if ($method === null || $method->stmts === null) {
				continue; // @codeCoverageIgnore the methods of a compiled template have bodies
			}

			$propName = 'prop_' . $entry['propIndex'] . '_' . $entry['name'];
			$newProps[] = $this->buildProp($propName, $entry['type'], $entry['line']);
			$insertStmt = new Expression(
				new Assign(new Variable($entry['name']), new StaticPropertyFetch(new Name('self'), $propName)),
			);
			$index = $this->findInsertIndex($method->stmts, $entry['line']);
			array_splice($method->stmts, $index, 0, [$insertStmt]);
		}

		if ($newProps !== []) {
			array_splice($class->stmts, 0, 0, $newProps);
		}
	}

	/**
	 * The method of the block whose body declares the variable by a `{varType}` at its top level.
	 */
	private function blockDeclaring(Class_ $class, string $relativePath, string $name, int $line): ?ClassMethod
	{
		$absoluteFile = $this->absoluteFor($relativePath);
		if (!$this->universe->contains($absoluteFile)) {
			return null;
		}

		foreach ($this->edgeIndex->factsFor($absoluteFile)->getBlockDeclaredVarLines() as $blockName => $lines) {
			if (($lines[$name] ?? null) === $line) {
				return $this->findMethod($class, BlockMethodName::of($blockName));
			}
		}

		return null;
	}

	/**
	 * @param array<string, array{kind: string, name: string, type: string, line: int, propIndex: int}> $byVarLine
	 * @param array<int, array<string, array{kind: string, name: string, type: string, line: int, propIndex: int}>> $byDefaultLine
	 * @param array<int, Property> $newProps
	 */
	private function rewriteMethodBody(
		ClassMethod $method,
		array $byVarLine,
		array $byDefaultLine,
		array &$newProps
	): void
	{
		if ($method->stmts === null) {
			return; // @codeCoverageIgnore the methods of a compiled template have bodies
		}

		$i = 0;
		while ($i < count($method->stmts)) {
			$stmt = $method->stmts[$i];
			$line = $stmt->getStartLine();

			$assign = $this->matchVarAssign($stmt);
			if (
				$assign !== null
				&& $assign->var instanceof Variable
				&& is_string($assign->var->name)
				&& isset($byVarLine[$line . ':' . $assign->var->name])
			) {
				$varName = $assign->var->name;
				$entry = $byVarLine[$line . ':' . $varName];
				$propName = 'prop_' . $entry['propIndex'] . '_' . $varName;
				$newProps[] = $this->buildProp($propName, $entry['type'], $entry['line']);

				$replacement = [
					new Expression(new Assign(new StaticPropertyFetch(new Name('self'), $propName), $assign->expr)),
					new Expression(
						new Assign(new Variable($varName), new StaticPropertyFetch(new Name('self'), $propName)),
					),
				];
				array_splice($method->stmts, $i, 1, self::onLinesOf($stmt, $replacement));
				$i += count($replacement);

				continue;
			}

			$pairs = $this->matchDefaultExtract($stmt) ?? $this->matchDefaultCoalesce($stmt);
			if ($pairs !== null) {
				$replacement = [];
				foreach ($pairs as [$name, $exprNode]) {
					$entry = $byDefaultLine[$line][$name] ?? null;
					if ($entry !== null) {
						$propName = 'prop_' . $entry['propIndex'] . '_' . $name;
						$newProps[] = $this->buildProp($propName, $entry['type'], $entry['line']);
						$replacement[] = new Expression(
							new Assign(new StaticPropertyFetch(new Name('self'), $propName), $exprNode),
						);
						$replacement[] = new Expression(
							new Coalesce(new Variable($name), new StaticPropertyFetch(new Name('self'), $propName)),
						);
					} else {
						$replacement[] = new Expression(new Coalesce(new Variable($name), $exprNode));
					}
				}

				array_splice($method->stmts, $i, 1, self::onLinesOf($stmt, $replacement));
				$i += count($replacement);

				continue;
			}

			$i++;
		}
	}

	/**
	 * Puts the statements written in place of one the template compiled on its lines, to report there.
	 *
	 * @param list<Stmt> $replacement
	 * @return list<Stmt>
	 */
	private static function onLinesOf(Stmt $original, array $replacement): array
	{
		$lines = ['startLine' => $original->getStartLine(), 'endLine' => $original->getEndLine()];
		foreach ((new NodeFinder())->find($replacement, static fn (Node $node): bool => true) as $node) {
			if ($node->getStartLine() < 0) {
				foreach ($lines as $name => $line) {
					$node->setAttribute($name, $line);
				}
			}
		}

		return $replacement;
	}

	private function matchVarAssign(Stmt $stmt): ?Assign
	{
		if ($stmt instanceof Expression && $stmt->expr instanceof Assign && $stmt->expr->var instanceof Variable) {
			return $stmt->expr;
		}

		return null;
	}

	/**
	 * @return array<int, array{string, Expr}>|null
	 */
	private function matchDefaultExtract(Stmt $stmt): ?array
	{
		if (
			!$stmt instanceof Expression
			|| !$stmt->expr instanceof FuncCall
			|| !$stmt->expr->name instanceof Name
			|| $stmt->expr->name->toString() !== 'extract'
			|| count($stmt->expr->args) !== 2
			|| !$stmt->expr->args[0] instanceof Arg
			|| !$stmt->expr->args[1] instanceof Arg
		) {
			return null;
		}

		$skipArg = $stmt->expr->args[1]->value;
		if (!$skipArg instanceof ConstFetch || $skipArg->name->toString() !== 'EXTR_SKIP') {
			return null;
		}

		$arrayArg = $stmt->expr->args[0]->value;
		if (!$arrayArg instanceof Array_) {
			return null;
		}

		$pairs = [];
		foreach ($arrayArg->items as $item) {
			if (!$item->key instanceof String_) {
				continue;
			}

			$pairs[] = [$item->key->value, $item->value];
		}

		return $pairs;
	}

	/**
	 * Matches the Latte 3 {default}: `$x ??= array_key_exists('x', get_defined_vars()) ? null : <expr>;`.
	 *
	 * @return array<int, array{string, Expr}>|null
	 */
	private function matchDefaultCoalesce(Stmt $stmt): ?array
	{
		if (
			!$stmt instanceof Expression
			|| !$stmt->expr instanceof Coalesce
			|| !$stmt->expr->var instanceof Variable
			|| !is_string($stmt->expr->var->name)
		) {
			return null;
		}

		$value = $stmt->expr->expr;
		if (
			!$value instanceof Ternary
			|| !$value->if instanceof ConstFetch
			|| strtolower($value->if->name->toString()) !== 'null'
			|| !$value->cond instanceof FuncCall
			|| !$value->cond->name instanceof Name
			|| $value->cond->name->toString() !== 'array_key_exists'
		) {
			return null;
		}

		return [[$stmt->expr->var->name, $value->else]];
	}

	/**
	 * @param array<int, Stmt> $stmts
	 */
	private function findInsertIndex(array $stmts, int $line): int
	{
		foreach ($stmts as $index => $stmt) {
			if ($stmt->getStartLine() >= $line) {
				return $index;
			}
		}

		foreach ($stmts as $index => $stmt) {
			if ($stmt instanceof Return_) {
				return $index;
			}
		}

		return count($stmts);
	}

	private function buildProp(string $name, string $type, int $line): Property
	{
		$lines = ['startLine' => $line, 'endLine' => $line];
		$property = new Property(
			Modifiers::PRIVATE | Modifiers::STATIC,
			[new PropertyProperty($name, null, $lines)],
			$lines,
		);
		$property->setDocComment(new Doc("/**\n * @var $type\n */"));

		return $property;
	}

	/**
	 * @return array<int, array{kind: string, name: string, type: string, line: int, propIndex: int}>
	 */
	private function buildPropPlan(Declarations $declarations): array
	{
		$entries = [];
		foreach ($declarations->getTypedVars() as [$name, $type, $line]) {
			$entries[] = ['kind' => 'var', 'name' => $name, 'type' => $type, 'line' => $line];
		}

		foreach ($declarations->getTypedDefaults() as [$name, $type, $line]) {
			$entries[] = ['kind' => 'default', 'name' => $name, 'type' => $type, 'line' => $line];
		}

		foreach ($declarations->getMidFileVarTypes() as [$name, $type, $line]) {
			$entries[] = ['kind' => 'varType', 'name' => $name, 'type' => $type, 'line' => $line];
		}

		$positions = [];
		foreach ($entries as $originalIndex => $entry) {
			$positions[] = [$entry['line'], $originalIndex];
		}

		usort($positions, static function (array $a, array $b): int {
			$byLine = $a[0] <=> $b[0];
			if ($byLine !== 0) {
				return $byLine;
			}

			return $a[1] <=> $b[1];
		});

		$plan = [];
		foreach ($positions as $propIndex => [, $originalIndex]) {
			$entry = $entries[$originalIndex];
			$plan[] = [
				'kind' => $entry['kind'],
				'name' => $entry['name'],
				'type' => $entry['type'],
				'line' => $entry['line'],
				'propIndex' => $propIndex,
			];
		}

		return $plan;
	}

}
