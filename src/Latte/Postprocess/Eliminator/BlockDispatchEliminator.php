<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Postprocess\Eliminator;

use OriPhpstan\Nette\Latte\Compile\BlockMethodName;
use OriPhpstan\Nette\Latte\Postprocess\BlockEntryScopes;
use OriPhpstan\Nette\Latte\Postprocess\GlobalPropertyFetchMatcher;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\BinaryOp\Plus;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\TryCatch;
use function array_diff;
use function array_intersect;
use function array_key_exists;
use function array_keys;
use function array_pop;
use function array_slice;
use function array_unique;
use function assert;
use function count;
use function in_array;
use function is_int;
use function is_string;

final class BlockDispatchEliminator extends EliminatorVisitor
{

	/**
	 * {include parent}: a parent block never lives in the same class, so only the
	 * get_defined_vars() argument is flattened.
	 */
	public const ROLE_PARENT_BLOCK = 'parentBlock';

	/** The dead if (false) {} mirror Latte 2 emits between enterBlockLayer() and the try. */
	public const ROLE_EMBED_DEAD_IF = 'embedDeadIf';

	/**
	 * Latte 3's dynamic block or include-file name: <stringOrNull>($ʟ_tmp = <expr>) ?? throw ...
	 * -> <expr>, the Latte 2 shape (addBlock($ʟ_nm = <expr>, ...), createTemplate(<expr>, ...)).
	 */
	public const ROLE_DYNAMIC_NAME = 'dynamicName';

	/**
	 * The arguments (Latte 3.0.29 and 3.1.11) of {include}, {embed}, {import}, {extends} and {sandbox} unpacked or keyed dynamically:
	 * <checkArguments>(<array>) -> <array>, returned unchanged once no key names an internal variable.
	 */
	public const ROLE_CHECKED_ARGUMENTS = 'checkedArguments';

	/**
	 * Latte 3's anonymous filtered {block |f}: (function () { extract(func_get_arg(0)); <body> })
	 * (get_defined_vars()) -> <body>, the Latte 2 shape inside the capture shell.
	 */
	public const ROLE_INLINE_BLOCK_CLOSURE = 'inlineBlockClosure';

	/**
	 * The position of a block's own {define} parameter among them, which DeclarationInjector sets on the block method's
	 * parameter: Latte binds it as $ʟ_args[position] ?? $ʟ_args['name'].
	 */
	public const OWN_PARAM_POSITION = 'oriBlockOwnParamPosition';

	/**
	 * Marks a block parameter the template's head assigns, which every caller has in its scope.
	 */
	public const HEAD_VARIABLE = 'oriBlockHeadVariable';

	/**
	 * The variables the template itself assigns before the place of the block and the block reads, which
	 * DeclarationInjector sets on the block method.
	 */
	public const ENTRY_VARIABLES = 'oriBlockEntryVariables';

	/** Marks a read of a variable a block is handed, whether it is defined there or not. */
	public const HANDED = 'latte.handed';

	/** The layer of the blocks in the body of an {embed}, on the call it is compiled to. */
	public const EMBED_LAYER = 'oriEmbedLayer';

	private const HELPERS_CLASS = Helpers::class;

	private const BLOCK_ARGS = 'ʟ_blockArgs';

	/** @var array<string, ClassMethod> */
	private array $methodsByName = [];

	/** @var array<int|string, list<string>> the methods of the blocks of an {embed}, by its layer */
	private array $embedLayers = [];

	/** @var array<ClassMethod> */
	private array $methodStack = [];

	public function describePattern(): string
	{
		return "\$this->renderBlock('name', get_defined_vars()[, contentType[, 'snippet']]) call sites (both the "
			. 'in-place 2-arg block-declaration render and the {include #block[, args]} 3-arg/4-arg forms) -> direct '
			. '$this->blockName(...) call, threading the callee\'s header-var params by name from the caller\'s own '
			. 'params and its own (define/positional-include) params from the vars-array argument, in declaration '
			. 'order; a vars array unpacking an array or keyed by an expression -> $ʟ_blockArgs = <array>; and the direct '
			. 'call with Helpers::blockArgument($ʟ_blockArgs, <own position>|null, <name>) for every parameter the caller '
			. 'does not thread; unresolvable call sites (dynamic block name, cross-file callee, unrecognized vars-array shape) '
			. 'are left as renderBlock(...) with the get_defined_vars() argument flattened to []; snippetDriver '
			. 'enter(...)/try/finally leave() shell -> try body statements only, calls dropped; '
			. '$this->global->snippetDriver->getHtmlId(<name expr>) -> Helpers::snippetId(<name expr>); '
			. '{embed file|block} enterBlockLayer(...)/dead if(false){} mirror/[copyBlockLayer()]/try{createTemplate(...)'
			. '->renderToContentType(...)|renderBlock(...)}finally{leaveBlockLayer()} shell -> try body statements only '
			. '(already-resolved direct block calls kept as-is by the renderBlock handling above), layer calls dropped; '
			. 'file-form createTemplate(<target>, <args>, "embed")->renderToContentType(...) -> Helpers::embedTemplate('
			. '<target>), <args> kept analyzed via a preceding Helpers::analyzed(<args>) statement; {include parent} '
			. '<parentBlock>(name, get_defined_vars()) argument flattened to []; <dynamicName> unwrapped to the '
			. 'assigned expression; <checkedArguments>(<args>) -> <args>; <inlineBlockClosure> IIFE -> its body: ' . $this->patterns()->describe();
	}

	/**
	 * @param array<Node> $nodes
	 * @return array<Node>|null
	 */
	public function beforeTraverse(array $nodes)
	{
		$this->methodsByName = [];
		$this->methodStack = [];

		foreach ($nodes as $node) {
			if (!$node instanceof Class_) {
				continue;
			}

			$this->embedLayers = BlockEntryScopes::embedLayers($node);
			foreach ($node->stmts as $stmt) {
				if ($stmt instanceof ClassMethod) {
					$this->methodsByName[$stmt->name->toString()] = $stmt;
				}
			}
		}

		return null;
	}

	/**
	 * @return Node|null
	 */
	public function enterNode(Node $node)
	{
		if ($node instanceof ClassMethod) {
			$this->methodStack[] = $node;
		}

		return null;
	}

	/**
	 * @return Node|array<Stmt>|null
	 */
	public function leaveNode(Node $node)
	{
		self::normalizeStatementList($node, fn (array $stmts): array => $this->normalizeStmts($stmts));

		if ($node instanceof Expression && $node->expr instanceof MethodCall && $this->isRenderBlockCall($node->expr)) {
			$unpacking = $this->rebuildUnpackingCall($node->expr);
			if ($unpacking !== null) {
				return $unpacking;
			}

			$direct = $this->rebuildDirectCall($node->expr);
			$block = $node->expr->args[0] ?? null;
			$read = $this->readOfHanded(
				$block instanceof Arg && $block->value instanceof String_
					? [BlockMethodName::of($block->value->value)]
					: array_keys($this->methodsByName),
				$node,
				$direct !== null,
			);
			$replacement = $direct ?? $this->dropGetDefinedVarsArg($node->expr);
			if ($replacement !== null) {
				return [...$read, new Expression($replacement)];
			}
		}

		if ($node instanceof Expression && $node->expr instanceof MethodCall && $this->isParentBlockCall($node->expr)) {
			$replacement = $this->dropGetDefinedVarsArg($node->expr);
			if ($replacement !== null) {
				return new Expression($replacement);
			}
		}

		if ($node instanceof Expression) {
			$body = $this->matchInlineBlockClosure($node);
			if ($body !== null) {
				return $body;
			}
		}

		if ($node instanceof Coalesce) {
			$unwrapped = $this->unwrapDynamicName($node);
			if ($unwrapped !== null) {
				return $unwrapped;
			}
		}

		if (
			$node instanceof StaticCall
			&& $node->class instanceof Name
			&& $node->name instanceof Identifier
			&& count($node->args) === 1
			&& $node->args[0] instanceof Arg
			&& !$node->args[0]->unpack
			&& !$node->args[0]->byRef
			&& $node->args[0]->name === null
			&& $this->patterns()->isStaticCall(
				self::ROLE_CHECKED_ARGUMENTS,
				$node->class->toString(),
				$node->name->toString(),
			)
		) {
			return $node->args[0]->value;
		}

		if ($node instanceof MethodCall && $this->isSnippetGetHtmlIdCall($node)) {
			return $this->buildSnippetIdCall($node);
		}

		if ($node instanceof ClassMethod) {
			array_pop($this->methodStack);
		}

		return null;
	}

	/**
	 * @param array<Stmt> $stmts
	 * @return array<Stmt>
	 */
	private function normalizeStmts(array $stmts): array
	{
		$result = [];
		$count = count($stmts);
		$i = 0;

		while ($i < $count) {
			$stmt = $stmts[$i];
			$next = $stmts[$i + 1] ?? null;

			if ($this->matchSnippetEnter($stmt) && $next instanceof TryCatch) {
				$body = $this->matchSnippetLeaveShell($next);
				if ($body !== null) {
					foreach ($this->normalizeStmts($body) as $bodyStmt) {
						$result[] = $bodyStmt;
					}

					$i += 2;

					continue;
				}
			}

			$embedShell = $this->tryMatchEmbedShell($stmts, $i);
			if ($embedShell !== null) {
				[$consumed, $bodyStmts] = $embedShell;
				foreach ($bodyStmts as $bodyStmt) {
					$result[] = $bodyStmt;
				}

				$i += $consumed;

				continue;
			}

			$result[] = $stmt;
			$i++;
		}

		return $result;
	}

	/**
	 * @param array<Stmt> $stmts
	 * @return array{int, array<Stmt>}|null
	 */
	private function tryMatchEmbedShell(array $stmts, int $i): ?array
	{
		if (!$this->matchEnterBlockLayer($stmts[$i] ?? null)) {
			return null;
		}

		$cursor = $i + 1;
		if ($this->patterns()->has(self::ROLE_EMBED_DEAD_IF)) {
			$deadIf = $stmts[$cursor] ?? null;
			if (!$deadIf instanceof If_ || !$this->isLiteralFalse($deadIf->cond)) {
				return null;
			}

			$cursor++;
		}

		if ($this->matchCopyBlockLayer($stmts[$cursor] ?? null)) {
			$cursor++;
		}

		$try = $stmts[$cursor] ?? null;
		if (!$try instanceof TryCatch) {
			return null;
		}

		$body = $this->matchLeaveBlockLayerShell($try);
		if ($body === null) {
			return null;
		}

		$enter = $stmts[$i] ?? null;
		assert($enter instanceof Expression && $enter->expr instanceof MethodCall);
		$layer = $enter->expr->args[0] ?? null;
		$layer = $layer instanceof Arg && $layer->value instanceof Int_ ? $layer->value->value : null;
		$methods = $layer === null ? [] : $this->embedLayers[$layer] ?? [];

		return [
			$cursor + 1 - $i,
			[
				...$this->readOfHanded($methods, $enter),
				...$this->normalizeStmts($this->rebuildEmbedBody($body, $layer)),
			],
		];
	}

	/**
	 * Reads the variables the method assigns for the blocks rendered here, which get them by get_defined_vars().
	 *
	 * @param list<string> $methods
	 * @param bool $areCalled whether the methods are called with their parameters
	 * @return list<Stmt>
	 */
	private function readOfHanded(array $methods, Stmt $at, bool $areCalled = false): array
	{
		$names = [];
		foreach ($methods as $name) {
			$method = $this->methodsByName[$name] ?? null;
			/** @var list<string> $variables */
			$variables = $method === null ? [] : $method->getAttribute(self::ENTRY_VARIABLES) ?? [];
			$names = [...$names, ...array_diff(
				$variables,
				$areCalled && $method !== null ? self::parameterNames($method) : [],
			)];
		}

		$caller = $this->methodStack[count($this->methodStack) - 1] ?? null;
		$args = [];
		foreach ($names === [] || $caller === null ? [] : array_unique(
			array_intersect($names, BlockEntryScopes::namesIn($caller->stmts ?? [])),
		) as $name) {
			$args[] = new Arg(new Variable($name, [self::HANDED => true] + $at->getAttributes()));
		}

		return $args === []
			? []
			: [
				new Expression(
					new StaticCall(
						new FullyQualified(self::HELPERS_CLASS),
						new Identifier('handed'),
						$args,
						$at->getAttributes(),
					),
					$at->getAttributes(),
				),
			];
	}

	private function matchEnterBlockLayer(?Stmt $stmt): bool
	{
		if (!$stmt instanceof Expression || !$stmt->expr instanceof MethodCall) {
			return false;
		}

		$call = $stmt->expr;
		$varsArg = $call->args[1] ?? null;

		return $this->isVariableNamed($call->var, 'this')
			&& $call->name instanceof Identifier
			&& $call->name->toString() === 'enterBlockLayer'
			&& count($call->args) === 2
			&& $varsArg instanceof Arg
			&& $varsArg->value instanceof FuncCall
			&& $this->isFuncCallNamed($varsArg->value, 'get_defined_vars');
	}

	private function isLiteralFalse(Expr $expr): bool
	{
		return $expr instanceof ConstFetch && $expr->name->toString() === 'false';
	}

	private function matchCopyBlockLayer(?Stmt $stmt): bool
	{
		if (!$stmt instanceof Expression || !$stmt->expr instanceof MethodCall) {
			return false;
		}

		$call = $stmt->expr;

		return $this->isVariableNamed($call->var, 'this')
			&& $call->name instanceof Identifier
			&& $call->name->toString() === 'copyBlockLayer'
			&& count($call->args) === 0;
	}

	/**
	 * @return array<Stmt>|null
	 */
	private function matchLeaveBlockLayerShell(TryCatch $node): ?array
	{
		if (count($node->catches) !== 0 || $node->finally === null || count($node->finally->stmts) !== 1) {
			return null;
		}

		$leaveStmt = $node->finally->stmts[0];
		if (!$leaveStmt instanceof Expression || !$leaveStmt->expr instanceof MethodCall) {
			return null;
		}

		$call = $leaveStmt->expr;
		$isLeave = $this->isVariableNamed($call->var, 'this')
			&& $call->name instanceof Identifier
			&& $call->name->toString() === 'leaveBlockLayer'
			&& count($call->args) === 0;

		return $isLeave ? $node->stmts : null;
	}

	/**
	 * @param array<Stmt> $stmts
	 * @return array<Stmt>
	 */
	private function rebuildEmbedBody(array $stmts, ?int $layer): array
	{
		$result = [];
		foreach ($stmts as $stmt) {
			$rebuilt = $this->rebuildCreateTemplateCall($stmt, $layer);
			if ($rebuilt !== null) {
				foreach ($rebuilt as $rebuiltStmt) {
					$result[] = $rebuiltStmt;
				}

				continue;
			}

			$result[] = $stmt;
		}

		return $result;
	}

	/**
	 * @return array<Stmt>|null
	 */
	private function rebuildCreateTemplateCall(Stmt $stmt, ?int $layer): ?array
	{
		if (!$stmt instanceof Expression || !$stmt->expr instanceof MethodCall) {
			return null;
		}

		$renderCall = $stmt->expr;
		if (!$renderCall->name instanceof Identifier || $renderCall->name->toString() !== 'renderToContentType') {
			return null;
		}

		$createCall = $renderCall->var;
		if (
			!$createCall instanceof MethodCall
			|| !$this->isVariableNamed($createCall->var, 'this')
			|| !$createCall->name instanceof Identifier
			|| $createCall->name->toString() !== 'createTemplate'
			|| count($createCall->args) !== 3
		) {
			return null;
		}

		$targetArg = $createCall->args[0];
		$argsArg = $createCall->args[1];
		if (!$targetArg instanceof Arg || !$argsArg instanceof Arg) {
			return null;
		}

		$at = $stmt->getAttributes();
		$result = [];
		if (!$this->isEmptyArrayLiteral($argsArg->value)) {
			$result[] = new Expression(
				new StaticCall(new FullyQualified(self::HELPERS_CLASS), new Identifier('analyzed'), [$argsArg], $at),
				$at,
			);
		}

		$result[] = new Expression(
			new StaticCall(
				new FullyQualified(self::HELPERS_CLASS),
				new Identifier('embedTemplate'),
				[$targetArg],
				[self::EMBED_LAYER => $layer] + $at,
			),
			$at,
		);

		return $result;
	}

	/**
	 * @return list<string>
	 */
	private static function parameterNames(ClassMethod $method): array
	{
		$names = [];
		foreach ($method->params as $param) {
			if ($param->var instanceof Variable && is_string($param->var->name)) {
				$names[] = $param->var->name;
			}
		}

		return $names;
	}

	private function isEmptyArrayLiteral(Expr $expr): bool
	{
		return $expr instanceof Array_ && $expr->items === [];
	}

	private function matchSnippetEnter(Stmt $stmt): bool
	{
		if (!$stmt instanceof Expression || !$stmt->expr instanceof MethodCall) {
			return false;
		}

		$call = $stmt->expr;

		return GlobalPropertyFetchMatcher::matches($call->var, 'snippetDriver')
			&& $call->name instanceof Identifier
			&& $call->name->toString() === 'enter'
			&& count($call->args) === 2;
	}

	/**
	 * @return array<Stmt>|null
	 */
	private function matchSnippetLeaveShell(TryCatch $node): ?array
	{
		if (count($node->catches) !== 0 || $node->finally === null || count($node->finally->stmts) !== 1) {
			return null;
		}

		$leaveStmt = $node->finally->stmts[0];
		if (!$leaveStmt instanceof Expression || !$leaveStmt->expr instanceof MethodCall) {
			return null;
		}

		$call = $leaveStmt->expr;
		$isLeave = GlobalPropertyFetchMatcher::matches($call->var, 'snippetDriver')
			&& $call->name instanceof Identifier
			&& $call->name->toString() === 'leave'
			&& count($call->args) === 0;

		return $isLeave ? $node->stmts : null;
	}

	private function isRenderBlockCall(MethodCall $node): bool
	{
		return $this->isVariableNamed($node->var, 'this')
			&& $node->name instanceof Identifier
			&& $node->name->toString() === 'renderBlock'
			&& count($node->args) >= 2;
	}

	private function isParentBlockCall(MethodCall $node): bool
	{
		return $this->isVariableNamed($node->var, 'this')
			&& $node->name instanceof Identifier
			&& $this->patterns()->hasName(self::ROLE_PARENT_BLOCK, $node->name->toString())
			&& count($node->args) >= 2;
	}

	/**
	 * @return array<Stmt>|null
	 */
	private function matchInlineBlockClosure(Expression $node): ?array
	{
		if (!$this->patterns()->has(self::ROLE_INLINE_BLOCK_CLOSURE)) {
			return null;
		}

		$call = $node->expr;
		if (!$call instanceof FuncCall || !$call->name instanceof Closure || count($call->args) !== 1) {
			return null;
		}

		$closure = $call->name;
		$arg = $call->args[0];
		if (
			$closure->params !== []
			|| $closure->uses !== []
			|| !$arg instanceof Arg
			|| !$arg->value instanceof FuncCall
			|| !$this->isFuncCallNamed($arg->value, 'get_defined_vars')
		) {
			return null;
		}

		$extract = $closure->stmts[0] ?? null;
		if (
			!$extract instanceof Expression
			|| !$extract->expr instanceof FuncCall
			|| !$this->isFuncCallNamed($extract->expr, 'extract')
			|| count($extract->expr->args) !== 1
		) {
			return null;
		}

		$extractArg = $extract->expr->args[0];
		if (
			!$extractArg instanceof Arg
			|| !$extractArg->value instanceof FuncCall
			|| !$this->isFuncCallNamed($extractArg->value, $this->patterns()->name(self::ROLE_INLINE_BLOCK_CLOSURE))
		) {
			return null;
		}

		return array_slice($closure->stmts, 1);
	}

	private function unwrapDynamicName(Coalesce $node): ?Expr
	{
		$call = $node->left;
		if (
			!$node->right instanceof Throw_
			|| !$call instanceof StaticCall
			|| !$call->class instanceof Name
			|| !$call->name instanceof Identifier
			|| count($call->args) !== 1
		) {
			return null;
		}

		if (
			!$this->patterns()->isStaticCall(
				self::ROLE_DYNAMIC_NAME,
				$call->class->toString(),
				$call->name->toString(),
			)
		) {
			return null;
		}

		$arg = $call->args[0];

		return $arg instanceof Arg && $arg->value instanceof Assign ? $arg->value->expr : null;
	}

	private function isSnippetGetHtmlIdCall(MethodCall $node): bool
	{
		return GlobalPropertyFetchMatcher::matches($node->var, 'snippetDriver')
			&& $node->name instanceof Identifier
			&& $node->name->toString() === 'getHtmlId'
			&& count($node->args) === 1;
	}

	private function buildSnippetIdCall(MethodCall $node): StaticCall
	{
		return new StaticCall(new FullyQualified(self::HELPERS_CLASS), new Identifier('snippetId'), $node->args);
	}

	private function rebuildDirectCall(MethodCall $node): ?MethodCall
	{
		$nameArg = $node->args[0] ?? null;
		if (!$nameArg instanceof Arg || !$nameArg->value instanceof String_) {
			return null;
		}

		$methodName = BlockMethodName::of($nameArg->value->value);
		$calleeMethod = $this->methodsByName[$methodName] ?? null;
		if ($calleeMethod === null) {
			return null;
		}

		$callerMethod = $this->methodStack[count($this->methodStack) - 1] ?? null;
		if ($callerMethod === null) {
			return null; // @codeCoverageIgnore Latte calls renderBlock() only inside a method of the template class
		}

		$callerParamNames = self::parameterNames($callerMethod);

		$varsArg = $node->args[1] ?? null;
		$extraValues = $varsArg instanceof Arg ? $this->extractExtraValues($varsArg->value) : null;
		if ($extraValues === null) {
			return null;
		}

		// The extra params of a param-less block are matched by name, own {define} params by position.
		$namedValues = $varsArg instanceof Arg ? $this->extractNamedValues($varsArg->value) : [];

		$newArgs = [];
		$cursor = 0;

		foreach ($calleeMethod->params as $param) {
			if (!$param->var instanceof Variable || !is_string($param->var->name)) {
				return null; // @codeCoverageIgnore a parameter of a parsed method is a named variable
			}

			$paramName = $param->var->name;

			// An explicit argument wins over a same-named caller local, as Latte extracts $ʟ_args last; checked first,
			// or a recursive self-include would thread the caller's own value.
			if (array_key_exists($paramName, $namedValues)) {
				$newArgs[] = new Arg($namedValues[$paramName]);

				continue;
			}

			if (in_array($paramName, $callerParamNames, true) || $param->getAttribute(self::HEAD_VARIABLE) === true) {
				$newArgs[] = new Arg(new Variable($paramName));

				continue;
			}

			if (!array_key_exists($cursor, $extraValues)) {
				return null;
			}

			$newArgs[] = new Arg($extraValues[$cursor]);
			$cursor++;
		}

		return new MethodCall(new Variable('this'), $methodName, $newArgs, $node->getAttributes());
	}

	/**
	 * Rebuilds a call whose arguments unpack an array or are keyed by an expression: they are evaluated once into a
	 * local, and each own parameter is what Latte binds from it, `$ʟ_args[position] ?? $ʟ_args['name']`.
	 *
	 * @return list<Stmt>|null
	 */
	private function rebuildUnpackingCall(MethodCall $node): ?array
	{
		$nameArg = $node->args[0] ?? null;
		$varsArg = $node->args[1] ?? null;
		if (!$nameArg instanceof Arg || !$nameArg->value instanceof String_ || !$varsArg instanceof Arg) {
			return null;
		}

		$array = $varsArg->value instanceof Plus ? $varsArg->value->left : $varsArg->value;
		if (!$array instanceof Array_ || !$this->hasUnnamedItem($array)) {
			return null;
		}

		$methodName = BlockMethodName::of($nameArg->value->value);
		$calleeMethod = $this->methodsByName[$methodName] ?? null;
		$callerMethod = $this->methodStack[count($this->methodStack) - 1] ?? null;
		if ($calleeMethod === null || $callerMethod === null) {
			return null;
		}

		$callerParamNames = self::parameterNames($callerMethod);

		$at = $node->getAttributes();
		$newArgs = [];
		foreach ($calleeMethod->params as $param) {
			if (!$param->var instanceof Variable || !is_string($param->var->name)) {
				return null; // @codeCoverageIgnore a parameter of a parsed method is a named variable
			}

			$paramName = $param->var->name;
			$position = $param->getAttribute(self::OWN_PARAM_POSITION);
			if (
				!is_int($position)
				&& (in_array($paramName, $callerParamNames, true) || $param->getAttribute(self::HEAD_VARIABLE) === true)
			) {
				$newArgs[] = new Arg(new Variable($paramName, $at), false, false, $at);

				continue;
			}

			$newArgs[] = new Arg(new StaticCall(
				new FullyQualified(self::HELPERS_CLASS, $at),
				new Identifier('blockArgument', $at),
				[
					new Arg(new Variable(self::BLOCK_ARGS, $at), false, false, $at),
					new Arg(
						is_int($position) ? new Int_($position, $at) : new ConstFetch(new Name('null', $at), $at),
						false,
						false,
						$at,
					),
					new Arg(new String_($paramName, $at), false, false, $at),
				],
				$at,
			), false, false, $at);
		}

		return [
			new Expression(new Assign(new Variable(self::BLOCK_ARGS, $at), $array, $at), $at),
			new Expression(
				new MethodCall(new Variable('this', $at), new Identifier($methodName, $at), $newArgs, $at),
				$at,
			),
		];
	}

	private function hasUnnamedItem(Array_ $array): bool
	{
		foreach ($array->items as $item) {
			if ($item->unpack || ($item->key !== null && !$item->key instanceof String_)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return array<Expr>|null
	 */
	private function extractExtraValues(Expr $expr): ?array
	{
		if (
			$expr instanceof FuncCall
			&& $this->isFuncCallNamed($expr, 'get_defined_vars')
			&& count($expr->args) === 0
		) {
			return [];
		}

		$array = $expr instanceof Plus ? $expr->left : $expr;

		return $array instanceof Array_ && !$this->hasUnnamedItem($array) ? $this->arrayItemValues($array) : null;
	}

	/**
	 * @return array<Expr> the positional item values; string-keyed items are matched by name
	 */
	private function arrayItemValues(Array_ $array): array
	{
		$values = [];
		foreach ($array->items as $item) {
			if (!$item->key instanceof String_) {
				$values[] = $item->value;
			}
		}

		return $values;
	}

	/**
	 * @return array<string, Expr>
	 */
	private function extractNamedValues(Expr $expr): array
	{
		$array = null;
		if ($expr instanceof Array_) {
			$array = $expr;
		} elseif ($expr instanceof Plus && $expr->left instanceof Array_) {
			$array = $expr->left;
		}

		if ($array === null) {
			return [];
		}

		$values = [];
		foreach ($array->items as $item) {
			if ($item->key instanceof String_) {
				$values[$item->key->value] = $item->value;
			}
		}

		return $values;
	}

	private function dropGetDefinedVarsArg(MethodCall $node): ?MethodCall
	{
		$arg = $node->args[1] ?? null;
		if (
			!$arg instanceof Arg
			|| !$arg->value instanceof FuncCall
			|| !$this->isFuncCallNamed($arg->value, 'get_defined_vars')
		) {
			return null;
		}

		$newArgs = $node->args;
		$newArgs[1] = new Arg(new Array_([]));

		return new MethodCall($node->var, $node->name, $newArgs);
	}

	private function isFuncCallNamed(FuncCall $node, string $name): bool
	{
		return $node->name instanceof Name && $node->name->toString() === $name;
	}

	private function isVariableNamed(Node $node, string $name): bool
	{
		return $node instanceof Variable && $node->name === $name;
	}

}
