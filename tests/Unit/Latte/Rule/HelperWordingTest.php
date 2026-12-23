<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Rule;

use Generator;
use OriPhpstan\Nette\Latte\Postprocess\FilterRewriter;
use OriPhpstan\Nette\Latte\Postprocess\FormTagMarker;
use OriPhpstan\Nette\Latte\Rule\HelperWording;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeAbstract;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\RuleErrorBuilder;
use ReflectionClass;
use ReflectionMethod;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function array_map;

final class HelperWordingTest extends BaseTestCase
{

	/**
	 * @param array<string, string> $attributes
	 * @param array<int, list<string>> $tags
	 *
	 * @dataProvider provideTags
	 */
	public function testAHelperIsNamedByTheTag(
		string $helper,
		string $expected,
		array $tags = [],
		array $attributes = []
	): void
	{
		$text = 'Parameter #1 $x of static method ' . Helpers::class . "::$helper() expects int.";
		self::assertTrue(HelperWording::concerns($text));
		self::assertSame(
			"Parameter #1 \$x of $expected expects int.",
			self::wording($helper, $tags, $attributes)->reword($text),
		);
	}

	/**
	 * @return Generator<string, array<mixed>>
	 */
	public function provideTags(): Generator
	{
		yield 'the tag of the line' => ['formObject', '{formContext}', [3 => ['input', 'formContext']]];
		yield 'the attribute without a tag on the line' => ['formObject', 'n:name', [2 => ['form']]];
		yield 'a tag without an attribute' => ['component', '{control}'];
		yield 'an attribute without a tag' => ['classes', 'n:class', [3 => ['form']]];
		yield 'a marked tag' => ['formField', '{inputError}', [3 => ['input']], [FormTagMarker::TAG_ATTRIBUTE => 'inputError']];
		yield 'a marked attribute' => ['formField', 'n:name', [3 => ['input']], [FormTagMarker::TAG_ATTRIBUTE => 'name']];
		yield 'a label on another line' => ['formLabel', '{label}', [9 => ['label']], [FormTagMarker::TAG_ATTRIBUTE => 'label']];
		yield 'an attribute of a label' => ['formLabel', 'n:label', [9 => ['input']], [FormTagMarker::TAG_ATTRIBUTE => 'label']];
		yield 'a filter' => ['slice', '|slice', [], [FilterRewriter::FILTER_PROVENANCE_ATTRIBUTE => 'slice']];
		yield 'a function' => [
			'presenterIsLinkCurrent',
			'function isLinkCurrent',
			[],
			[FilterRewriter::FUNCTION_PROVENANCE_ATTRIBUTE => 'isLinkCurrent'],
		];

		yield 'a value of an attribute' => ['htmlStyleAttribute', 'the attribute'];
	}

	public function testEachHelperTakingAWrittenValueHasATitle(): void
	{
		$plumbing = [
			'capturedString', // takes no argument
			'filterInfo',
			'oneOf', // takes anything
			'unknownFilter',
			'untypedFilter',
			'untypedFunction',
			'analyzed',
			'edgeScope', // called by the compiled code with values of its own
			'blockArgument',
			'templateTypeInstance',
		];
		$callables = ['presenterIsLinkCurrent', 'presenterIsModuleCurrent', 'hasBlock', 'hasTemplate', 'modifyDate', 'absoluteUrl', 'slice', 'limit'];

		$untitled = [];
		foreach ((new ReflectionClass(Helpers::class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
			$text = 'static method ' . Helpers::class . '::' . $method->getName() . '()';
			if (self::wording($method->getName())->reword($text) === $text) {
				$untitled[] = $method->getName();
			}
		}

		self::assertEqualsCanonicalizing([...$plumbing, ...$callables], $untitled);
	}

	public function testAMethodOfTheTemplate(): void
	{
		$text = static fn (string $method): string => "Parameter #1 \$name of method Latte\\Runtime\\Template::$method() expects string.";
		$expected = static fn (string $tag): string => "Parameter #1 \$name of $tag expects string.";
		$create = self::call('createTemplate', [], [new Variable('n'), new Variable('params'), new String_('sandbox')]);

		self::assertSame(
			$expected('{sandbox}'),
			self::wordingOf($create, [3 => ['include', 'sandbox']])->reword($text('createTemplate')),
		);
		self::assertSame(
			$text('createTemplate'),
			self::wordingOf($create, [3 => ['include']])->reword($text('createTemplate')),
		);
		self::assertSame(
			$expected('{include}'),
			self::wording('renderBlock', [3 => ['include']])->reword($text('renderBlock')),
		);
		self::assertSame($text('renderBlock'), self::wording('renderBlock')->reword($text('renderBlock')));
	}

	public function testAHelperOfLatte(): void
	{
		$text = 'Static method Latte\Essential\Filters::upper() invoked with 2 parameters, 1 required.';

		self::assertSame($text, self::wording('upper')->reword($text));
		self::assertSame(
			'|upper invoked with 2 parameters, 1 required.',
			self::wording('upper', [], [FilterRewriter::FILTER_PROVENANCE_ATTRIBUTE => 'upper'])->reword($text),
		);
		self::assertSame(
			'n:tag has x.',
			self::wording('validateTagChange')->reword(
				'Static method Latte\Runtime\HtmlHelpers::validateTagChange() has x.',
			),
		);
		self::assertSame(
			'Function clamp has x.',
			self::wording('clamp', [], [FilterRewriter::FUNCTION_PROVENANCE_ATTRIBUTE => 'clamp'])
				->reword('Static method Latte\Essential\Filters::clamp() has x.'),
		);
		self::assertFalse(HelperWording::concerns('Static method App\Filters::upper() has x.'));
	}

	public function testThePositionOfAParameterBehindTheContentType(): void
	{
		$info = new StaticCall(new FullyQualified(Helpers::class), new Identifier('filterInfo'));
		$call = self::call('trim', [FilterRewriter::FILTER_PROVENANCE_ATTRIBUTE => 'trim'], [$info, new Variable('n')]);

		self::assertSame(
			'Parameter $s of |trim expects string.',
			self::wordingOf($call)->reword(
				'Parameter #2 $s of static method Latte\Essential\Filters::trim() expects string.',
			),
		);
	}

	/**
	 * @dataProvider provideCompiledCode
	 */
	public function testAFindingOfTheCompiledCode(
		bool $expected,
		string $identifier,
		string $message,
		?int $line = null
	): void
	{
		$call = self::call('sort', [FilterRewriter::FILTER_PROVENANCE_ATTRIBUTE => 'sort']);

		self::assertSame($expected, HelperWording::isOfCompiledCode(self::error($identifier, $message, $line), $call));
	}

	/**
	 * @return Generator<string, array{0: bool, 1: string, 2: string, 3?: int}>
	 */
	public function provideCompiledCode(): Generator
	{
		$filters = 'Call to method sort() of internal class Latte\Essential\Filters.';

		yield 'the class of a filter' => [true, 'method.internalClass', $filters];
		yield 'a finding of this library' => [false, 'orisai.internalClass', $filters];
		yield 'another finding on it' => [false, 'argument.type', $filters];
		yield 'a class of the project' => [false, 'method.internalClass', 'Call to method sort() of internal class A.'];
		yield 'a call without a line' => [true, 'classConstant.internalClass', 'Access to constant on internal class A.', -1];
		yield 'the iterator' => [true, 'new.internalClass', 'Instantiation of internal class Latte\Essential\CachingIterator.'];
		yield 'the storage of {cache}' => [
			true,
			'argument.type',
			'Parameter #1 $cacheStorage of static method Nette\Bridges\CacheLatte\CacheMacro::createCache() expects x.',
		];
	}

	public function testAHelperOfLatteTheTemplateNames(): void
	{
		self::assertFalse(HelperWording::isOfCompiledCode(
			self::error(
				'method.internalClass',
				'Call to method sort() of internal class Latte\Essential\Filters.',
				null,
			),
			self::call('sort'),
		));
	}

	private static function error(string $identifier, string $message, ?int $line): IdentifierRuleError
	{
		$builder = RuleErrorBuilder::message($message)->identifier($identifier);

		return $line === null ? $builder->build() : $builder->line($line)->build();
	}

	/**
	 * @param array<int, list<string>> $tags
	 * @param array<string, string> $attributes
	 */
	private static function wording(string $method, array $tags = [], array $attributes = []): HelperWording
	{
		return self::wordingOf(self::call($method, $attributes), $tags);
	}

	/**
	 * @param array<int, list<string>> $tags
	 */
	private static function wordingOf(NodeAbstract $node, array $tags = []): HelperWording
	{
		return new HelperWording($node, array_map(
			static fn (array $names): array => array_map(
				static fn (string $name): array => ['name' => $name, 'column' => 1],
				$names,
			),
			$tags,
		));
	}

	/**
	 * @param array<string, string> $attributes
	 * @param list<StaticCall|Variable|String_> $args
	 */
	private static function call(string $method, array $attributes = [], array $args = []): MethodCall
	{
		return new MethodCall(
			new Variable('this'),
			$method,
			array_map(static fn ($arg): Arg => new Arg($arg), $args),
			$attributes + ['startLine' => 3, 'endLine' => 3],
		);
	}

}
