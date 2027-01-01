<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Postprocess;

use OriPhpstan\Nette\Latte\Bridge\CallableFact;
use OriPhpstan\Nette\Latte\Compile\Diagnostic;
use OriPhpstan\Nette\Latte\Customs\TemplateTypeCustoms;
use OriPhpstan\Nette\Latte\Postprocess\Eliminator\FamilyPatterns;
use OriPhpstan\Nette\Latte\Postprocess\Eliminator\PatternSet;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use OriPhpstan\Nette\Latte\Version\ShapeFamily;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArgPlaceholder;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\VariadicPlaceholder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitor\CloningVisitor;
use PhpParser\NodeVisitorAbstract;
use function array_merge;
use function array_slice;
use function assert;
use function count;
use function in_array;
use function sprintf;
use function strtolower;
use function ucfirst;
use const PHP_VERSION_ID;

final class FilterRewriter extends NodeVisitorAbstract
{

	/**
	 * Node attribute carrying the filter name as called onto the node a filter call is rewritten to; never set on a
	 * function call.
	 */
	public const FILTER_PROVENANCE_ATTRIBUTE = 'latte.filterProvenance';

	/**
	 * Node attribute carrying the function name as called onto the node a function call is rewritten to, which keeps
	 * LatteProvenanceTipRule from tipping it by the macro line map.
	 */
	public const FUNCTION_PROVENANCE_ATTRIBUTE = 'latte.functionProvenance';

	/**
	 * The renderers registering the callable a call checks, on each call made for a name the renderers reaching the
	 * template register with different callables.
	 */
	public const VARIANT_RENDERERS_ATTRIBUTE = 'latte.variantRenderers';

	public const POSSIBLY_UNKNOWN_FILTER = 'orisai.nette.latte.possiblyUnknownFilter';

	public const POSSIBLY_UNKNOWN_FUNCTION = 'orisai.nette.latte.possiblyUnknownFunction';

	private const FILTER_INFO_TEMP = "\u{29F}_fi";

	private const VARIANT_ARGUMENT_TEMP = "\u{29F}_fv";

	private const CAPTURED_STRING_TEMP = "\u{29F}_tmp";

	/** The content-type conversion wrapping a filtered block/{translate} output. */
	public const ROLE_CONVERT_TO = 'convertTo';

	/**
	 * The variable a compiled Latte 3 function call passes first, the template, which FunctionExecutor hands only to
	 * a callable whose first parameter is typed `Latte\Runtime\Template`.
	 */
	public const ROLE_FUNCTION_TEMPLATE_ARG = 'functionTemplateArg';

	private const FILTER_INFO_CLASS_NAMES = ['Latte\Runtime\FilterInfo', 'LR\FilterInfo'];

	private PatternSet $patterns;

	private ?FilterTable $filterTable = null;

	private ?FunctionTable $functionTable = null;

	private ?string $templateTypeClass = null;

	private ?TemplateTypeCustoms $templateTypeCustoms = null;

	private ?RenderTimeCallableSet $renderTimeFilters = null;

	private ?RenderTimeCallableSet $renderTimeFunctions = null;

	private int $variantCalls = 0;

	/** @var array<Diagnostic> */
	private array $diagnostics = [];

	public function __construct(ShapeFamily $family)
	{
		$this->patterns = FamilyPatterns::for($family, self::class);
	}

	/**
	 * @param array<Stmt> $stmts
	 * @return array<Diagnostic>
	 */
	public function rewrite(
		array $stmts,
		FilterTable $filterTable,
		FunctionTable $functionTable,
		?string $templateTypeClass = null,
		?TemplateTypeCustoms $templateTypeCustoms = null,
		?RenderTimeCallableSet $renderTimeFilters = null,
		?RenderTimeCallableSet $renderTimeFunctions = null
	): array
	{
		$this->filterTable = $filterTable;
		$this->functionTable = $functionTable;
		$this->templateTypeClass = $templateTypeClass;
		$this->templateTypeCustoms = $templateTypeCustoms;
		$this->renderTimeFilters = $renderTimeFilters;
		$this->renderTimeFunctions = $renderTimeFunctions;
		$this->diagnostics = [];

		$traverser = new NodeTraverser();
		$traverser->addVisitor($this);
		$traverser->traverse($stmts);

		return $this->diagnostics;
	}

	/**
	 * @return Node|int|null
	 */
	public function leaveNode(Node $node)
	{
		if ($node instanceof Expression && $this->isFilterInfoAssign($node->expr)) {
			return NodeVisitor::REMOVE_NODE;
		}

		if ($node instanceof MethodCall && $this->isFilterContentCall($node)) {
			return $this->rewriteFilterContent($node);
		}

		if ($node instanceof StaticCall && $this->isConvertToCall($node)) {
			return $this->rewriteConvertToCall($node);
		}

		if ($node instanceof FuncCall && $node->name instanceof PropertyFetch) {
			$filterName = $this->matchFiltersAccessor($node->name);
			if ($filterName !== null) {
				return $this->rewriteResolvedCall($filterName, $node->args, $node->getStartLine(), 'filter');
			}

			$functionName = $this->matchGlobalFnAccessor($node->name);
			if ($functionName !== null) {
				$receivesTemplate = $this->functionTable !== null
					&& $this->functionTable->receivesTemplate(strtolower($functionName));

				return $this->rewriteResolvedCall(
					$functionName,
					$receivesTemplate ? $node->args : $this->withoutTemplateArg($node->args),
					$node->getStartLine(),
					'function',
				);
			}
		}

		$ownCallable = $this->matchFunctionCallable($node);
		if ($ownCallable !== null) {
			return $this->rewriteResolvedCall(
				$ownCallable,
				[new VariadicPlaceholder()],
				$node->getStartLine(),
				'function',
			);
		}

		// A custom function compiles as a literal function call, as Compiler::$functions holds the stock ones only; a
		// name no table knows is a real PHP function and stays.
		if ($node instanceof FuncCall && $node->name instanceof Name) {
			$literalName = $node->name->toString();
			$known = $this->functionTable !== null
				&& (
					$this->functionTable->resolveForTemplate(
						strtolower($literalName),
						$this->templateTypeClass,
						$this->templateTypeCustoms,
						$literalName,
						$this->renderTimeFunctions,
					) !== null
					|| $this->functionTable->registeredSpelling(
						$literalName,
						$this->templateTypeClass,
						$this->templateTypeCustoms,
						$this->renderTimeFunctions,
					) !== null
				);

			if ($known) {
				return $this->rewriteResolvedCall($literalName, $node->args, $node->getStartLine(), 'function');
			}

			// A name no table knows and PHP does not declare is a function call PHPStan reports as missing;
			// with the render-time functions open, or a render of a file not known registering it, it may exist after all.
			$openSite = $this->renderTimeFunctions !== null ? $this->renderTimeFunctions->firstOpenSite() : null;
			$diagnostic = $this->elsewhereDiagnostic($literalName, 'function', $node->getStartLine())
				?? ($openSite === null
					? null
					: self::possiblyUnknownDiagnostic('function', $literalName, $node->getStartLine(), $openSite));
			if (
				$diagnostic !== null
				&& $this->renderTimeFunctions !== null
				&& !$this->renderTimeFunctions->hasFunction($literalName)
			) {
				$this->diagnostics[] = $diagnostic;
				$call = new StaticCall(
					new FullyQualified(Helpers::class),
					new Identifier('unknownFilter'),
					$node->args,
					['startLine' => $node->getStartLine(), 'endLine' => $node->getStartLine()],
				);
				$call->setAttribute(self::FUNCTION_PROVENANCE_ATTRIBUTE, $literalName);

				return $call;
			}
		}

		// Children are rewritten first, so a $ʟ_tmp = Helpers::capturedString() inlined into the filterContent call
		// after it is dead.
		if ($node instanceof ClassMethod && $node->stmts !== null) {
			$node->stmts = $this->inlineCapturedStringTemps($node->stmts);
		}

		if ($node instanceof If_) {
			$node->stmts = $this->inlineCapturedStringTemps($node->stmts);
		}

		if ($node instanceof Foreach_) {
			$node->stmts = $this->inlineCapturedStringTemps($node->stmts);
		}

		return null;
	}

	/**
	 * @param array<Stmt> $stmts
	 * @return array<Stmt>
	 */
	private function inlineCapturedStringTemps(array $stmts): array
	{
		$result = [];
		$count = count($stmts);
		$i = 0;

		while ($i < $count) {
			$stmt = $stmts[$i];
			$next = $stmts[$i + 1] ?? null;

			if ($next !== null && $this->isCapturedStringTempAssign($stmt)) {
				$inlined = $this->inlineTempVariable($next);
				if ($inlined !== null) {
					$result[] = $inlined;
					$i += 2;

					continue;
				}
			}

			$result[] = $stmt;
			$i++;
		}

		return $result;
	}

	private function isCapturedStringTempAssign(Stmt $stmt): bool
	{
		if (!$stmt instanceof Expression || !$stmt->expr instanceof Assign) {
			return false;
		}

		if (!$this->isVariableNamed($stmt->expr->var, self::CAPTURED_STRING_TEMP)) {
			return false;
		}

		$call = $stmt->expr->expr;

		return $call instanceof StaticCall
			&& $call->class instanceof Name
			&& $call->class->toString() === Helpers::class
			&& $call->name instanceof Identifier
			&& $call->name->toString() === 'capturedString';
	}

	private function inlineTempVariable(Stmt $stmt): ?Stmt
	{
		// Passed in, never referenced inside: phpat sees an anonymous class as namespace-less and would fail the
		// architecture test on the reference.
		$visitor = new class (self::CAPTURED_STRING_TEMP, Helpers::class) extends NodeVisitorAbstract {

			private string $variableName;

			private string $helpersClass;

			public bool $replaced = false;

			public function __construct(string $variableName, string $helpersClass)
			{
				$this->variableName = $variableName;
				$this->helpersClass = $helpersClass;
			}

			/**
			 * @return Node|null
			 */
			public function leaveNode(Node $node)
			{
				if ($node instanceof Variable && $node->name === $this->variableName) {
					$this->replaced = true;

					return new StaticCall(
						new FullyQualified($this->helpersClass),
						new Identifier('capturedString'),
						[],
					);
				}

				return null;
			}

		};

		$traverser = new NodeTraverser();
		$traverser->addVisitor($visitor);
		/** @var array<Stmt> $result */
		$result = $traverser->traverse([$stmt]);

		return $visitor->replaced ? $result[0] : null;
	}

	private function isFilterInfoAssign(Expr $expr): bool
	{
		if (!$expr instanceof Assign || !$this->isVariableNamed($expr->var, self::FILTER_INFO_TEMP)) {
			return false;
		}

		$new = $expr->expr;

		return $new instanceof New_
			&& $new->class instanceof Name
			&& in_array($new->class->toString(), self::FILTER_INFO_CLASS_NAMES, true);
	}

	private function isFilterContentCall(MethodCall $node): bool
	{
		if (!$node->name instanceof Identifier || $node->name->toString() !== 'filterContent') {
			return false;
		}

		return $this->matchFiltersReceiver($node->var) && count($node->args) >= 2;
	}

	private function rewriteFilterContent(MethodCall $node): Expr
	{
		$nameArg = $node->args[0];
		if (!$nameArg instanceof Arg || !$nameArg->value instanceof String_) {
			return $node;
		}

		$restArgs = array_slice($node->args, 2);

		return $this->rewriteResolvedCall($nameArg->value->value, $restArgs, $node->getStartLine(), 'filter');
	}

	/**
	 * Matches the LR\Filters::convertTo($ʟ_fi, $type, ...) static call the |escape modifier wraps filtered content in.
	 */
	private function isConvertToCall(StaticCall $node): bool
	{
		if (
			!$node->class instanceof Name
			|| !$node->name instanceof Identifier
			|| !$this->patterns->isStaticCall(self::ROLE_CONVERT_TO, $node->class->toString(), $node->name->toString())
		) {
			return false;
		}

		$first = $node->args[0] ?? null;

		return $first instanceof Arg && $this->isVariableNamed($first->value, self::FILTER_INFO_TEMP);
	}

	private function rewriteConvertToCall(StaticCall $node): StaticCall
	{
		$node->args[0] = new Arg($this->filterInfoCall());

		return $node;
	}

	/**
	 * @param array<Arg|ArgPlaceholder|VariadicPlaceholder> $args
	 * @return array<Arg|ArgPlaceholder|VariadicPlaceholder>
	 */
	private function withoutTemplateArg(array $args): array
	{
		$first = $args[0] ?? null;
		if (
			$this->patterns->has(self::ROLE_FUNCTION_TEMPLATE_ARG)
			&& $first instanceof Arg
			&& $this->isVariableNamed($first->value, $this->patterns->name(self::ROLE_FUNCTION_TEMPLATE_ARG))
		) {
			return array_slice($args, 1);
		}

		return $args;
	}

	/**
	 * @param array<Arg|VariadicPlaceholder> $args
	 */
	private function rewriteResolvedCall(string $name, array $args, int $line, string $kind): Expr
	{
		if ($kind === 'filter') {
			$resolved = $this->filterTable !== null
				? $this->filterTable->resolveForTemplate(
					strtolower($name),
					$this->templateTypeClass,
					$this->templateTypeCustoms,
					$name,
					$this->renderTimeFilters,
				)
				: null;
			$stub = $resolved !== null ? $resolved[5] : null;
		} else {
			$resolved = $this->functionTable !== null
				? $this->functionTable->resolveForTemplate(
					strtolower($name),
					$this->templateTypeClass,
					$this->templateTypeCustoms,
					$name,
					$this->renderTimeFunctions,
				)
				: null;
			$stub = $resolved !== null ? $resolved[5] : null;
		}

		// Newly built nodes carry no line, and an error reported on one would land on line -1.
		$attributes = ['startLine' => $line, 'endLine' => $line];

		if ($resolved === null) {
			$this->diagnostics[] = $this->unresolvedDiagnostic($name, $line, $kind);

			$unknownCall = new StaticCall(
				new FullyQualified(Helpers::class),
				new Identifier('unknownFilter'),
				$args,
				$attributes,
			);

			if ($kind === 'function') {
				$unknownCall->setAttribute(self::FUNCTION_PROVENANCE_ATTRIBUTE, $name);
			}

			return $unknownCall;
		}

		$witness = $this->pathWitness($name, $kind);
		if ($witness !== null) {
			$this->diagnostics[] = new Diagnostic(
				$kind === 'filter' ? self::POSSIBLY_UNKNOWN_FILTER : self::POSSIBLY_UNKNOWN_FUNCTION,
				"Latte $kind '$name' might not exist.",
				$line,
				ucfirst($witness) . '.',
			);
		} else {
			$engineWay = $this->engineWayDiagnostic($name, $kind, $line);
			if ($engineWay !== null) {
				$this->diagnostics[] = $engineWay;
			}
		}

		[$class, $method, $isContentAware, $scoped, $isStatic] = $resolved;

		$renderTime = $kind === 'filter' ? $this->renderTimeFilters : $this->renderTimeFunctions;
		$variants = $renderTime !== null && !$scoped && $class === Helpers::class && $method === 'untypedFilter'
			? $renderTime->variants($name)
			: [];
		if (count($variants) > 1) {
			return $this->variantCalls($name, $kind, $variants, $args, $line);
		}

		$finalArgs = $isContentAware
			? array_merge([new Arg($this->filterInfoCall())], $args)
			: $args;

		if ($stub !== null) {
			$call = new FuncCall(self::stubAt($stub, $line), $finalArgs, $attributes);
			$call->setAttribute(
				$kind === 'filter' ? self::FILTER_PROVENANCE_ATTRIBUTE : self::FUNCTION_PROVENANCE_ATTRIBUTE,
				$name,
			);

			return $call;
		}

		// A static method dispatches as Class::method(): through `->` PHPStan reports staticMethod.dynamicCall.
		$call = $isStatic
			? $this->staticOrFunctionCall($class, $method, $finalArgs, $attributes)
			: $this->instanceCall($class, $method, $finalArgs, $attributes);

		if ($kind === 'filter') {
			$call->setAttribute(self::FILTER_PROVENANCE_ATTRIBUTE, $name);
		} else {
			$call->setAttribute(self::FUNCTION_PROVENANCE_ATTRIBUTE, $name);
		}

		return $call;
	}

	/**
	 * One call per callable the renderers register, each checked on its own, the arguments evaluated once into
	 * temporaries the later calls read; the value is any of their results.
	 *
	 * @param non-empty-list<array{array{string, string, bool, bool, Closure|null}, list<string>}> $variants
	 * @param array<Arg|VariadicPlaceholder> $args
	 */
	private function variantCalls(string $name, string $kind, array $variants, array $args, int $line): Expr
	{
		$attributes = ['startLine' => $line, 'endLine' => $line];
		$first = [];
		$later = [];
		$index = $this->variantCalls++;
		foreach ($args as $position => $arg) {
			if (!$arg instanceof Arg) {
				$first[] = $arg;
				$later[] = $arg;

				continue;
			}

			$temp = self::VARIANT_ARGUMENT_TEMP . $index . '_' . $position;
			$first[] = new Arg(
				new Assign(new Variable($temp, $attributes), $arg->value, $attributes),
				$arg->byRef,
				$arg->unpack,
				$arg->getAttributes(),
				$arg->name,
			);
			$later[] = new Arg(
				new Variable($temp, $attributes),
				$arg->byRef,
				$arg->unpack,
				$arg->getAttributes(),
				$arg->name,
			);
		}

		$calls = [];
		foreach ($variants as $position => [[$class, $method, $isContentAware, $isStatic, $stub], $renderers]) {
			$callArgs = $position === 0 ? $first : $later;
			$finalArgs = $isContentAware ? array_merge([new Arg($this->filterInfoCall())], $callArgs) : $callArgs;
			if ($stub !== null) {
				$call = new FuncCall(self::stubAt($stub, $line), $finalArgs, $attributes);
			} elseif ($isStatic) {
				$call = $this->staticOrFunctionCall($class, $method, $finalArgs, $attributes);
			} else {
				$call = $this->instanceCall($class, $method, $finalArgs, $attributes);
			}

			if ($kind === 'filter') {
				$call->setAttribute(self::FILTER_PROVENANCE_ATTRIBUTE, $name);
			} else {
				$call->setAttribute(self::FUNCTION_PROVENANCE_ATTRIBUTE, $name);
			}

			$call->setAttribute(self::VARIANT_RENDERERS_ATTRIBUTE, $renderers);
			$calls[] = new Arg($call);
		}

		return new StaticCall(new FullyQualified(Helpers::class), new Identifier('oneOf'), $calls, $attributes);
	}

	private function engineWayDiagnostic(string $name, string $kind, int $line): ?Diagnostic
	{
		$table = $kind === 'filter' ? $this->filterTable : $this->functionTable;
		$renderTime = $kind === 'filter' ? $this->renderTimeFilters : $this->renderTimeFunctions;
		if ($table === null || $renderTime === null) {
			return null;
		}

		$availability = $renderTime->configuredAvailability($name);
		if ($availability === null) {
			return null;
		}

		$reason = $availability['reason'] ?? 'no way rendering this template registers it';

		return $availability['certain']
			? new Diagnostic(
				'orisai.nette.latte.unknownFilter',
				sprintf("Unknown Latte %s '%s'.", $kind, $name),
				$line,
				ucfirst($reason) . '.',
			)
			: new Diagnostic(
				$kind === 'filter' ? self::POSSIBLY_UNKNOWN_FILTER : self::POSSIBLY_UNKNOWN_FUNCTION,
				sprintf("Latte %s '%s' might not exist.", $kind, $name),
				$line,
				ucfirst($reason) . '.',
			);
	}

	/** The witness of a name registered by some renders reaching the template only, and known from nothing else. */
	private function pathWitness(string $name, string $kind): ?string
	{
		$renderTime = $kind === 'filter' ? $this->renderTimeFilters : $this->renderTimeFunctions;
		$witness = $renderTime !== null ? $renderTime->witness($name) : null;
		if ($witness === null || ($kind === 'function' && $renderTime->hasFunction($name))) {
			return null;
		}

		$table = $kind === 'filter' ? $this->filterTable : $this->functionTable;
		$otherwise = $table !== null
			? $table->resolveForTemplate(strtolower($name), $this->templateTypeClass, $this->templateTypeCustoms, $name)
			: null;

		return $otherwise === null ? $witness : null;
	}

	/**
	 * What a name only a render of a file not known registers gets.
	 */
	private function elsewhereDiagnostic(string $name, string $kind, int $line): ?Diagnostic
	{
		$renderTime = $kind === 'filter' ? $this->renderTimeFilters : $this->renderTimeFunctions;
		$anywhere = $renderTime === null ? null : $renderTime->anywhere($name);

		return $anywhere === null
			? null
			: new Diagnostic(
				$kind === 'filter' ? self::POSSIBLY_UNKNOWN_FILTER : self::POSSIBLY_UNKNOWN_FUNCTION,
				sprintf("Latte %s '%s' might not exist.", $kind, $name),
				$line,
				ucfirst($anywhere) . '.',
			);
	}

	private function unresolvedDiagnostic(string $name, int $line, string $kind): Diagnostic
	{
		if ($kind === 'filter') {
			$spelling = $this->filterTable !== null
				? $this->filterTable->registeredSpelling(
					$name,
					$this->templateTypeClass,
					$this->templateTypeCustoms,
					$this->renderTimeFilters,
				)
				: null;
		} else {
			$spelling = $this->functionTable !== null
				? $this->functionTable->registeredSpelling(
					$name,
					$this->templateTypeClass,
					$this->templateTypeCustoms,
					$this->renderTimeFunctions,
				)
				: null;
		}

		if ($spelling !== null) {
			return new Diagnostic(
				$kind === 'filter' ? 'orisai.nette.latte.filterCaseMismatch' : 'orisai.nette.latte.functionCaseMismatch',
				"Latte $kind '$name' differs in case from the registered '$spelling'.",
				$line,
				"Latte 3 resolves $kind names case-sensitively.",
			);
		}

		$elsewhere = $this->elsewhereDiagnostic($name, $kind, $line);
		if ($elsewhere !== null) {
			return $elsewhere;
		}

		$openSite = $kind === 'filter' && $this->renderTimeFilters !== null
			? $this->renderTimeFilters->firstOpenSite()
			: null;
		if ($openSite !== null) {
			return self::possiblyUnknownDiagnostic('filter', $name, $line, $openSite);
		}

		$unaskedLoaders = $kind === 'filter' && $this->filterTable !== null
			? $this->filterTable->getUnaskedFilterLoaders()
			: null;
		if ($unaskedLoaders !== null) {
			return new Diagnostic(
				self::POSSIBLY_UNKNOWN_FILTER,
				"Latte filter '$name' might not exist.",
				$line,
				"The engine's filter loaders are not asked, as $unaskedLoaders.",
			);
		}

		$late = $kind === 'filter' && $this->renderTimeFilters !== null
			? $this->renderTimeFilters->lateRegistration($name)
			: null;
		if ($late !== null) {
			return new Diagnostic(
				'orisai.nette.latte.unknownFilter',
				"Unknown Latte filter '$name'.",
				$line,
				"$late registers it only after rendering the template.",
			);
		}

		return new Diagnostic(
			'orisai.nette.latte.unknownFilter',
			$kind === 'filter' ? "Unknown Latte filter '$name'." : "Unknown Latte function '$name'.",
			$line,
		);
	}

	/**
	 * @param array{class: string, method: string, reason: CallableFact::OPEN_*} $openSite
	 */
	private static function possiblyUnknownDiagnostic(
		string $kind,
		string $name,
		int $line,
		array $openSite
	): Diagnostic
	{
		if ($openSite['reason'] === CallableFact::OPEN_LOADER) {
			$registration = 'adds a filter loader';
		} elseif ($openSite['reason'] === CallableFact::OPEN_UNREADABLE) {
			$registration = 'adds an extension it cannot read';
		} elseif ($openSite['reason'] === CallableFact::OPEN_INCLUDE) {
			$registration = 'includes a file the trace does not follow';
		} elseif ($openSite['reason'] === CallableFact::OPEN_UNREAD_CALL) {
			$registration = 'hands the template to code the trace does not read';
		} elseif ($openSite['reason'] === CallableFact::OPEN_STORED) {
			$registration = 'stores the template where the trace does not follow it';
		} elseif ($openSite['reason'] === CallableFact::OPEN_RENDERER_UNREAD_CALL) {
			$registration = 'hands itself to code the trace does not read';
		} elseif ($openSite['reason'] === CallableFact::OPEN_RENDERER_STORED) {
			$registration = 'stores itself where the trace does not follow it';
		} elseif ($openSite['reason'] === CallableFact::OPEN_REPLACED) {
			$registration = 'replaces its template with one the trace does not follow';
		} elseif ($openSite['reason'] === CallableFact::OPEN_UNATTRIBUTED) {
			$registration = 'renders a template the trace does not see created';
		} else {
			$registration = "registers {$kind}s with a dynamic name";
		}

		return new Diagnostic(
			$kind === 'filter' ? self::POSSIBLY_UNKNOWN_FILTER : self::POSSIBLY_UNKNOWN_FUNCTION,
			sprintf("Latte %s '%s' might not exist.", $kind, $name),
			$line,
			sprintf(
				'Its renderer %s %s in %s, so the %ss of this template are not known completely.',
				$openSite['class'],
				$registration,
				$openSite['method'],
				$kind,
			),
		);
	}

	/**
	 * @param array<Arg|VariadicPlaceholder> $args
	 * @param array<string, int> $attributes
	 */
	private function staticOrFunctionCall(string $class, string $method, array $args, array $attributes): Expr
	{
		return $class === ''
			? new FuncCall(new FullyQualified($method), $args, $attributes)
			: new StaticCall(new FullyQualified($class), new Identifier($method), $args, $attributes);
	}

	/**
	 * Calls the method on Helpers::templateTypeInstance(), a typed stand-in for the instance only Latte's runtime
	 * creates.
	 *
	 * @param array<Arg|VariadicPlaceholder> $args
	 * @param array<string, int> $attributes
	 */
	private function instanceCall(string $class, string $method, array $args, array $attributes): MethodCall
	{
		$receiver = new StaticCall(
			new FullyQualified(Helpers::class),
			new Identifier('templateTypeInstance'),
			[new Arg(new ClassConstFetch(new FullyQualified($class), new Identifier('class')))],
			$attributes,
		);

		return new MethodCall($receiver, new Identifier($method), $args, $attributes);
	}

	/** A copy of the stub on the call's line, so that errors its signature causes report on the template line. */
	private static function stubAt(Closure $stub, int $line): Closure
	{
		$traverser = new NodeTraverser();
		$traverser->addVisitor(new CloningVisitor());
		$traverser->addVisitor(new class ($line) extends NodeVisitorAbstract {

			private int $line;

			public function __construct(int $line)
			{
				$this->line = $line;
			}

			/**
			 * @return null
			 */
			public function enterNode(Node $node)
			{
				$node->setAttribute('startLine', $this->line);
				$node->setAttribute('endLine', $this->line);

				return null;
			}

		});

		$copy = $traverser->traverse([$stub])[0];
		assert($copy instanceof Closure);

		return $copy;
	}

	private function filterInfoCall(): StaticCall
	{
		return new StaticCall(new FullyQualified(Helpers::class), new Identifier('filterInfo'), []);
	}

	private function matchFiltersAccessor(PropertyFetch $node): ?string
	{
		if (!$node->name instanceof Identifier) {
			return null;
		}

		return $this->matchFiltersReceiver($node->var) ? $node->name->toString() : null;
	}

	private function matchFiltersReceiver(Node $node): bool
	{
		return $node instanceof PropertyFetch
			&& $node->name instanceof Identifier
			&& $node->name->toString() === 'filters'
			&& $this->isVariableNamed($node->var, 'this');
	}

	private function matchGlobalFnAccessor(PropertyFetch $node): ?string
	{
		return $node->name instanceof Identifier && $this->isGlobalFn($node->var) ? $node->name->toString() : null;
	}

	/**
	 * The function {=own(...)} names: ($this->global->fn->getAll()['own'])(...), which Latte 3.0 writes for every PHP as
	 * \Closure::fromCallable($this->global->fn->getAll()['own']).
	 */
	private function matchFunctionCallable(Node $node): ?string
	{
		if ($node instanceof FuncCall) {
			$callable = $node->isFirstClassCallable() ? $node->name : null;
		} elseif (
			$node instanceof StaticCall
			&& PHP_VERSION_ID >= 80100
			&& $node->class instanceof Name
			&& $node->class->toString() === 'Closure'
			&& $node->name instanceof Identifier
			&& $node->name->toString() === 'fromCallable'
			&& count($node->args) === 1
		) {
			$callable = $node->args[0] instanceof Arg ? $node->args[0]->value : null;
		} else {
			return null;
		}

		return $callable instanceof ArrayDimFetch
			&& $callable->dim instanceof String_
			&& $callable->var instanceof MethodCall
			&& $callable->var->name instanceof Identifier
			&& $callable->var->name->toString() === 'getAll'
			&& $this->isGlobalFn($callable->var->var)
				? $callable->dim->value
				: null;
	}

	/**
	 * Whether the node is `$this->global->fn`.
	 */
	private function isGlobalFn(Node $node): bool
	{
		return $node instanceof PropertyFetch
			&& $node->name instanceof Identifier
			&& $node->name->toString() === 'fn'
			&& $node->var instanceof PropertyFetch
			&& $node->var->name instanceof Identifier
			&& $node->var->name->toString() === 'global'
			&& $this->isVariableNamed($node->var->var, 'this');
	}

	private function isVariableNamed(Node $node, string $name): bool
	{
		return $node instanceof Variable && $node->name === $name;
	}

}
