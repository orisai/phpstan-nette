<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Postprocess;

use OriPhpstan\Nette\Latte\Bridge\CallableFact;
use OriPhpstan\Nette\Latte\Customs\HarvestedCustoms;
use OriPhpstan\Nette\Latte\Customs\TemplateTypeCustoms;
use OriPhpstan\Nette\Latte\Postprocess\FilterRewriter;
use OriPhpstan\Nette\Latte\Postprocess\FilterTable;
use OriPhpstan\Nette\Latte\Postprocess\FunctionTable;
use OriPhpstan\Nette\Latte\Postprocess\RenderTimeCallableSet;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use OriPhpstan\Nette\Latte\Version\ShapeFamily;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\VariadicPlaceholder;
use PHPStan\Parser\Parser;
use PHPStan\Php\PhpVersion;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\EliminatorRun;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Filters\FilterHelpers;
use Tests\OriPhpstan\Nette\Unit\Latte\Customs\Fixtures\ProcessParamsQualificationFixture;
use function str_repeat;
use const PHP_VERSION_ID;

final class FilterRewriterTest extends BaseTestCase
{

	public function testResolvedFilterCallCarriesProvenanceAttributeAndSourceLine(): void
	{
		$expression = $this->filtersAccessorExpression('webalize', 5);

		self::rewriter()->rewrite(
			[$expression],
			self::filterTable(),
			self::functionTable(),
		);

		$call = $expression->expr;
		self::assertInstanceOf(StaticCall::class, $call);
		self::assertSame('webalize', $call->getAttribute(FilterRewriter::FILTER_PROVENANCE_ATTRIBUTE));
		self::assertSame(5, $call->getStartLine());
		self::assertSame(5, $call->getEndLine());
	}

	public function testProvenanceAttributeUsesTheAsCalledCasingNotTheLowercasedTableKey(): void
	{
		$expression = $this->filtersAccessorExpression('webAlize', 1);

		self::rewriter()->rewrite(
			[$expression],
			self::filterTable(),
			self::functionTable(),
		);

		self::assertSame('webAlize', $expression->expr->getAttribute(FilterRewriter::FILTER_PROVENANCE_ATTRIBUTE));
	}

	public function testUnknownFilterFallbackNeverCarriesProvenanceAttributeButStillGetsALine(): void
	{
		$expression = $this->filtersAccessorExpression('definitelyNotAFilter', 3);

		self::rewriter()->rewrite(
			[$expression],
			self::filterTable(),
			self::functionTable(),
		);

		$call = $expression->expr;
		self::assertInstanceOf(StaticCall::class, $call);
		self::assertNull($call->getAttribute(FilterRewriter::FILTER_PROVENANCE_ATTRIBUTE));
		self::assertSame(3, $call->getStartLine());
	}

	public function testUnknownFilterIsCertainWhileNoLoaderWasLeftUnasked(): void
	{
		$diagnostics = self::rewriter()->rewrite(
			[$this->filtersAccessorExpression('definitelyNotAFilter', 3)],
			self::filterTable(),
			self::functionTable(),
		);

		self::assertCount(1, $diagnostics);
		self::assertSame('orisai.nette.latte.unknownFilter', $diagnostics[0]->getIdentifier());
	}

	public function testUnknownFilterIsPossiblyUnknownWhenTheLoadersWereNotAsked(): void
	{
		$diagnostics = self::rewriter()->rewrite(
			[$this->filtersAccessorExpression('definitelyNotAFilter', 3)],
			new FilterTable(
				TestAdapter::create()->defaultCallables(),
				HarvestedCustoms::empty()->withoutFilterLoaders(
					'the analysed templates could not be scanned for filter names',
				),
			),
			self::functionTable(),
		);

		self::assertCount(1, $diagnostics);
		self::assertSame(FilterRewriter::POSSIBLY_UNKNOWN_FILTER, $diagnostics[0]->getIdentifier());
		self::assertSame(
			'Latte filter \'definitelyNotAFilter\' might not exist. | The engine\'s filter loaders are not asked, as the analysed templates could not be scanned for filter names.',
			$diagnostics[0]->getMessage() . ' | ' . $diagnostics[0]->getTip(),
		);
		self::assertSame(3, $diagnostics[0]->getLatteLine());
	}

	/**
	 * @param CallableFact::OPEN_* $reason
	 *
	 * @dataProvider provideOpenReasons
	 */
	public function testUnknownFilterIsPossiblyUnknownWhenARendererLeavesTheFiltersOpen(
		string $reason,
		string $tip
	): void
	{
		$diagnostics = self::rewriter()->rewrite(
			[$this->filtersAccessorExpression('definitelyNotAFilter', 3)],
			self::filterTable(),
			self::functionTable(),
			null,
			null,
			new RenderTimeCallableSet(
				[],
				[['class' => 'ArticleControl', 'method' => 'render', 'reason' => $reason]],
				false,
			),
		);

		self::assertCount(1, $diagnostics);
		self::assertSame(FilterRewriter::POSSIBLY_UNKNOWN_FILTER, $diagnostics[0]->getIdentifier());
		self::assertSame(
			"Latte filter 'definitelyNotAFilter' might not exist. | Its renderer ArticleControl $tip in render, so the"
			. ' filters of this template are not known completely.',
			$diagnostics[0]->getMessage() . ' | ' . $diagnostics[0]->getTip(),
		);
	}

	/**
	 * @return iterable<string, array{CallableFact::OPEN_*, string}>
	 */
	public function provideOpenReasons(): iterable
	{
		yield 'loader' => [CallableFact::OPEN_LOADER, 'adds a filter loader'];
		yield 'unreadable' => [CallableFact::OPEN_UNREADABLE, 'adds an extension it cannot read'];
		yield 'include' => [CallableFact::OPEN_INCLUDE, 'includes a file the trace does not follow'];
		yield 'unread call' => [CallableFact::OPEN_UNREAD_CALL, 'hands the template to code the trace does not read'];
		yield 'stored' => [CallableFact::OPEN_STORED, 'stores the template where the trace does not follow it'];
		yield 'renderer in unread call' => [
			CallableFact::OPEN_RENDERER_UNREAD_CALL,
			'hands itself to code the trace does not read',
		];

		yield 'renderer stored' => [CallableFact::OPEN_RENDERER_STORED, 'stores itself where the trace does not follow it'];
		yield 'replaced' => [
			CallableFact::OPEN_REPLACED,
			'replaces its template with one the trace does not follow',
		];

		yield 'unattributed' => [CallableFact::OPEN_UNATTRIBUTED, 'renders a template the trace does not see created'];
		yield 'dynamic name' => [CallableFact::OPEN_DYNAMIC_NAME, 'registers filters with a dynamic name'];
	}

	/**
	 * @dataProvider provideCallsOfOtherProperties
	 */
	public function testCallOfAPropertyOtherThanAFilterOrFunctionStays(string $code): void
	{
		$expression = self::parseExpression($code);
		$call = $expression->expr;

		$diagnostics = self::rewriter()->rewrite([$expression], self::filterTable(), self::functionTable());

		self::assertSame([], $diagnostics);
		self::assertSame($call, $expression->expr);
		self::assertInstanceOf(FuncCall::class, $call);
		self::assertInstanceOf(PropertyFetch::class, $call->name);
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public function provideCallsOfOtherProperties(): iterable
	{
		yield 'dynamic property name' => ['($this->filters->{$name})($x);'];
		yield 'fn of a variable' => ['($item->fn->clamp)($x);'];
		yield 'fn of a dynamic property' => ['($this->{$name}->fn->clamp)($x);'];
		yield 'fn of another property' => ['($this->local->fn->clamp)($x);'];
	}

	public function testFilterContentOfANameNotLiteralStays(): void
	{
		$expression = self::parseExpression('$this->filters->filterContent($name, $info, $s);');
		$call = $expression->expr;

		$diagnostics = self::rewriter()->rewrite([$expression], self::filterTable(), self::functionTable());

		self::assertSame([], $diagnostics);
		self::assertSame($call, $expression->expr);
	}

	public function testFilterTheRenderersRegisterDifferentlyIsCheckedAsEachOfItsCallables(): void
	{
		$stub = new Closure(['params' => [new Param(new Variable('value'))]]);
		$renderTime = new RenderTimeCallableSet(
			['shorten' => [Helpers::class, 'untypedFilter', false, true, null]],
			[],
			false,
			null,
			[],
			[],
			null,
			['shorten' => [
				[[FilterHelpers::class, 'format', false, false, null], ['ArticleControl']],
				[[FilterHelpers::class, 'email', false, true, $stub], ['CommentControl']],
			]],
		);
		$expression = self::parseExpression('($this->filters->shorten)(...);', 4);

		self::rewriter()->rewrite(
			[$expression],
			self::filterTable(),
			self::functionTable(),
			null,
			null,
			$renderTime,
		);

		$oneOf = $expression->expr;
		self::assertInstanceOf(StaticCall::class, $oneOf);
		self::assertCount(2, $oneOf->args);
		[$instance, $stubbed] = $oneOf->args;
		self::assertInstanceOf(Arg::class, $instance);
		self::assertInstanceOf(MethodCall::class, $instance->value);
		self::assertInstanceOf(VariadicPlaceholder::class, $instance->value->args[0]);
		self::assertSame(
			['ArticleControl'],
			$instance->value->getAttribute(FilterRewriter::VARIANT_RENDERERS_ATTRIBUTE),
		);
		self::assertInstanceOf(Arg::class, $stubbed);
		self::assertInstanceOf(FuncCall::class, $stubbed->value);
		self::assertInstanceOf(Closure::class, $stubbed->value->name);
		self::assertNotSame($stub, $stubbed->value->name);
		self::assertSame(4, $stubbed->value->name->getStartLine());
		self::assertInstanceOf(VariadicPlaceholder::class, $stubbed->value->args[0]);
	}

	/**
	 * A resolved function call carries the function's name the provenance tip rule checks, never the filter provenance
	 * attribute.
	 */
	public function testResolvedFunctionCallCarriesTheFunctionNameNeverTheFilterProvenanceAttribute(): void
	{
		$call = $this->rewriteGlobalFnCall('clamp', 7);

		self::assertNull($call->getAttribute(FilterRewriter::FILTER_PROVENANCE_ATTRIBUTE));
		self::assertSame('clamp', $call->getAttribute(FilterRewriter::FUNCTION_PROVENANCE_ATTRIBUTE));
		self::assertSame(7, $call->getStartLine());
	}

	/**
	 * @dataProvider provideFunctionCallable
	 */
	public function testCallableOfAFunctionIsThatOfItsRegisteredCallable(string $code): void
	{
		$expression = self::parseExpression($code, 3);

		self::assertSame([], self::rewriter()->rewrite([$expression], self::filterTable(), self::functionTable()));

		$call = $expression->expr;
		self::assertInstanceOf(StaticCall::class, $call);
		self::assertSame('clamp', $call->getAttribute(FilterRewriter::FUNCTION_PROVENANCE_ATTRIBUTE));
		self::assertInstanceOf(VariadicPlaceholder::class, $call->args[0]);
		self::assertSame(3, $call->getStartLine());
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function provideFunctionCallable(): iterable
	{
		yield 'first-class callable' => ["(\$this->global->fn->getAll()['clamp'])(...);"];

		if (PHP_VERSION_ID >= 80100) {
			yield 'closure from a callable' => ["\Closure::fromCallable(\$this->global->fn->getAll()['clamp']);"];
		}
	}

	/**
	 * @dataProvider provideOtherCallable
	 */
	public function testOtherCallableStays(string $code): void
	{
		$expression = self::parseExpression($code);
		$call = $expression->expr;

		self::rewriter()->rewrite([$expression], self::filterTable(), self::functionTable());

		self::assertSame($call, $expression->expr);
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function provideOtherCallable(): iterable
	{
		yield 'a call' => ["(\$this->global->fn->getAll()['clamp'])(\$x);"];
		yield 'a computed name' => ['($this->global->fn->getAll()[$name])(...);'];
		yield 'another table' => ["(\$item->global->fn->getAll()['clamp'])(...);"];
		yield 'another method' => ["(\$this->global->fn->all()['clamp'])(...);"];
		yield 'another static method' => ["\Closure::bind(\$this->global->fn->getAll()['clamp']);"];
		yield 'two arguments' => ["\Closure::fromCallable(\$this->global->fn->getAll()['clamp'], 1);"];
	}

	public function testUnknownFunctionFallbackAlsoCarriesTheFunctionName(): void
	{
		$call = $this->rewriteGlobalFnCall('definitelyNotAFunction', 9);

		self::assertNull($call->getAttribute(FilterRewriter::FILTER_PROVENANCE_ATTRIBUTE));
		self::assertSame(
			'definitelyNotAFunction',
			$call->getAttribute(FilterRewriter::FUNCTION_PROVENANCE_ATTRIBUTE),
		);
		self::assertSame(9, $call->getStartLine());
	}

	public function testFilterCallNeverCarriesTheFunctionName(): void
	{
		$expression = $this->filtersAccessorExpression('webalize', 1);

		self::rewriter()->rewrite(
			[$expression],
			self::filterTable(),
			self::functionTable(),
		);

		self::assertNull($expression->expr->getAttribute(FilterRewriter::FUNCTION_PROVENANCE_ATTRIBUTE));
	}

	/**
	 * A per-template filter dispatches through Helpers::templateTypeInstance() and carries the same provenance tip as
	 * other filters.
	 */
	public function testPerTemplateFilterDispatchesViaTemplateTypeInstanceAndStillCarriesTheProvenanceTip(): void
	{
		$expression = $this->filtersAccessorExpression('docFilter', 4);

		self::rewriter()->rewrite(
			[$expression],
			self::filterTable(),
			self::functionTable(),
			ProcessParamsQualificationFixture::class,
			$this->templateTypeCustoms(),
		);

		$call = $expression->expr;
		self::assertInstanceOf(MethodCall::class, $call);
		self::assertSame('docFilter', $call->getAttribute(FilterRewriter::FILTER_PROVENANCE_ATTRIBUTE));

		$receiver = $call->var;
		self::assertInstanceOf(StaticCall::class, $receiver);
		self::assertInstanceOf(Identifier::class, $receiver->name);
		self::assertSame('templateTypeInstance', $receiver->name->toString());

		$classArg = $receiver->args[0];
		self::assertInstanceOf(Arg::class, $classArg);
		self::assertInstanceOf(ClassConstFetch::class, $classArg->value);
		self::assertInstanceOf(Name::class, $classArg->value->class);
		self::assertSame(ProcessParamsQualificationFixture::class, $classArg->value->class->toString());
	}

	/** A call site whose file declares another or no {templateType} class never reaches a per-template filter. */
	public function testUnrelatedTemplateTypeClassNeverReachesAnotherClasssPerTemplateFilter(): void
	{
		$expression = $this->filtersAccessorExpression('docFilter', 1);

		self::rewriter()->rewrite(
			[$expression],
			self::filterTable(),
			self::functionTable(),
			self::class,
			$this->templateTypeCustoms(),
		);

		$call = $expression->expr;
		self::assertInstanceOf(StaticCall::class, $call);
		self::assertInstanceOf(Identifier::class, $call->name);
		self::assertSame('unknownFilter', $call->name->toString());
	}

	/**
	 * Latte 3 passes the template as a function's first argument; the table entries take the author's arguments only.
	 *
	 * @group latte3
	 */
	public function testLatte3LeadingTemplateArgumentIsDroppedFromAFunctionCall(): void
	{
		$call = $this->rewriteGlobalFnCall('clamp', 7, [new Arg(new Variable('this')), new Arg(new Variable('x'))]);

		self::assertCount(1, $call->args);
		self::assertInstanceOf(Arg::class, $call->args[0]);
		self::assertInstanceOf(Variable::class, $call->args[0]->value);
		self::assertSame('x', $call->args[0]->value->name);
	}

	/**
	 * @group latte2
	 */
	public function testLatte2KeepsAFunctionCallsLeadingThisArgument(): void
	{
		$call = $this->rewriteGlobalFnCall('clamp', 7, [new Arg(new Variable('this')), new Arg(new Variable('x'))]);

		self::assertCount(2, $call->args);
	}

	/**
	 * @group latte3
	 */
	public function testLatte3InstanceMethodFilterDispatchesThroughATypedInstance(): void
	{
		$expression = $this->filtersAccessorExpression('number', 2);

		self::rewriter()->rewrite([$expression], self::filterTable(), self::functionTable());

		$call = $expression->expr;
		self::assertInstanceOf(MethodCall::class, $call);
		self::assertSame('number', $call->getAttribute(FilterRewriter::FILTER_PROVENANCE_ATTRIBUTE));
		$receiver = $call->var;
		self::assertInstanceOf(StaticCall::class, $receiver);
		self::assertInstanceOf(Identifier::class, $receiver->name);
		self::assertSame('templateTypeInstance', $receiver->name->toString());
		$classArg = $receiver->args[0];
		self::assertInstanceOf(Arg::class, $classArg);
		self::assertInstanceOf(ClassConstFetch::class, $classArg->value);
		self::assertInstanceOf(Name::class, $classArg->value->class);
		self::assertSame('Latte\Essential\Filters', $classArg->value->class->toString());
	}

	/**
	 * @dataProvider provideConvertToLines
	 */
	public function testConvertToOfTheFamilyGetsTheFilterInfoStandIn(string $latteLine, string $class): void
	{
		$fi = new Variable("\u{29F}_fi");
		$convertTo = new StaticCall(new Name($class), new Identifier('convertTo'), [
			new Arg($fi),
			new Arg(new String_('html')),
			new Arg(new Variable('s')),
		]);
		$other = new StaticCall(new Name('Latte\Runtime\Other'), new Identifier('convertTo'), [
			new Arg(new Variable("\u{29F}_fi")),
			new Arg(new String_('html')),
			new Arg(new Variable('s')),
		]);
		$stmts = [new Expression($convertTo), new Expression($other)];

		(new FilterRewriter(EliminatorRun::family($latteLine)))->rewrite(
			$stmts,
			self::filterTable(),
			self::functionTable(),
		);

		$rewritten = $convertTo->args[0];
		self::assertInstanceOf(Arg::class, $rewritten);
		self::assertInstanceOf(StaticCall::class, $rewritten->value);
		self::assertInstanceOf(Identifier::class, $rewritten->value->name);
		self::assertSame('filterInfo', $rewritten->value->name->toString());
		$kept = $other->args[0];
		self::assertInstanceOf(Arg::class, $kept);
		self::assertInstanceOf(Variable::class, $kept->value);
		self::assertSame($fi->name, $kept->value->name);
	}

	/**
	 * @return iterable<string, array{string, string}>
	 */
	public function provideConvertToLines(): iterable
	{
		yield 'latte 2' => [ShapeFamily::LATTE_2, 'Latte\Runtime\Filters'];
		yield 'latte 3.0' => [ShapeFamily::LATTE_30, 'Latte\Runtime\Filters'];
		yield 'latte 3.1' => [ShapeFamily::LATTE_31, 'Latte\Runtime\Helpers'];
	}

	private static function rewriter(): FilterRewriter
	{
		return new FilterRewriter(TestAdapter::factory()->family());
	}

	private static function filterTable(): FilterTable
	{
		return new FilterTable(TestAdapter::create()->defaultCallables());
	}

	private static function functionTable(): FunctionTable
	{
		return new FunctionTable(TestAdapter::create()->defaultCallables());
	}

	private function templateTypeCustoms(): TemplateTypeCustoms
	{
		/** @var Parser $parser */
		$parser = PHPStanTestCase::getContainer()->getService('currentPhpVersionSimpleParser');

		return new TemplateTypeCustoms(new PhpVersion(70400), $parser, TestAdapter::factoryFor('2.11.7.0'));
	}

	/**
	 * @param list<Arg>|null $args
	 */
	private function rewriteGlobalFnCall(string $functionName, int $line, ?array $args = null): StaticCall
	{
		$globalFetch = new PropertyFetch(new Variable('this'), 'global');
		$fnFetch = new PropertyFetch($globalFetch, 'fn');
		$nameFetch = new PropertyFetch($fnFetch, $functionName);
		$funcCall = new FuncCall(
			$nameFetch,
			$args ?? [new Arg(new Variable('x'))],
			['startLine' => $line, 'endLine' => $line],
		);
		$expression = new Expression($funcCall, ['startLine' => $line, 'endLine' => $line]);

		self::rewriter()->rewrite(
			[$expression],
			self::filterTable(),
			self::functionTable(),
		);

		$call = $expression->expr;
		self::assertInstanceOf(StaticCall::class, $call);

		return $call;
	}

	private static function parseExpression(string $code, int $line = 1): Expression
	{
		/** @var Parser $parser */
		$parser = PHPStanTestCase::getContainer()->getService('currentPhpVersionSimpleParser');
		$stmts = $parser->parseString('<?php ' . str_repeat("\n", $line - 1) . $code);
		self::assertInstanceOf(Expression::class, $stmts[0]);

		return $stmts[0];
	}

	/** FilterRewriter reads the matched node's own start line, not the wrapping expression's. */
	private function filtersAccessorExpression(string $filterName, int $line): Expression
	{
		$filtersFetch = new PropertyFetch(new Variable('this'), 'filters');
		$nameFetch = new PropertyFetch($filtersFetch, $filterName);
		$funcCall = new FuncCall($nameFetch, [new Arg(new Variable('x'))], ['startLine' => $line, 'endLine' => $line]);

		return new Expression($funcCall, ['startLine' => $line, 'endLine' => $line]);
	}

}
