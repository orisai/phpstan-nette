<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Inference\EventContextLocator;
use OriPhpstan\Nette\Forms\Rule\Effects\Bodies;
use OriPhpstan\Nette\Forms\Rule\Effects\Selection;
use OriPhpstan\Nette\Forms\Rule\ReadPoint;
use OriPhpstan\Trace\Facts\VariableEffectsBuilder;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;
use ReflectionClass;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function array_filter;
use function array_values;
use function file_get_contents;

// The syntax a read point consults is walked once per body (the tracing core's variable effects) and statement list,
// never once per read: a builder of n controls each reading the one before, and a handler reading every control, cost
// the walks of a file that grows with n.
final class ReadPointCostTest extends BaseTestCase
{

	private const NODES_PER_CONTROL = 70;

	public function testTheSyntaxOfAReadPointIsWalkedOncePerFunction(): void
	{
		$small = self::visitedFor(100);
		$large = self::visitedFor(200);

		self::assertLessThanOrEqual(self::NODES_PER_CONTROL * 100, $small);
		self::assertLessThanOrEqual(self::NODES_PER_CONTROL * 200, $large);
		self::assertLessThanOrEqual(2 * $small + self::NODES_PER_CONTROL, $large);
	}

	// The count above sees only the core's effects pass and the statement lists the read point scans.
	public function testEveryWalkOfAReadPointIsCounted(): void
	{
		foreach ([ReadPoint::class, EventContextLocator::class, Bodies::class, Selection::class] as $class) {
			$file = (new ReflectionClass($class))->getFileName();
			self::assertIsString($file);
			self::assertStringNotContainsString('NodeFinder', (string) file_get_contents($file), $class);
		}
	}

	public function testAnswersAreTheSameWhenTheMemoIsWarm(): void
	{
		[$ast, $reads] = self::builder(20);
		$first = self::answers($ast, $reads);
		self::assertSame($first, self::answers($ast, $reads));
		self::assertCount(24, $first);
		self::assertSame([true, false, false, null, null, false, null, null], $first[1]);
		self::assertSame([false, false, false, 'onSuccess', 'onSuccess', true, null, '$form'], $first[19]);
	}

	private static function visitedFor(int $controls): int
	{
		[$ast, $reads] = self::builder($controls);
		$before = VariableEffectsBuilder::visits() + ReadPoint::scanned(); // @phpstan-ignore staticMethod.internalClass
		self::answers($ast, $reads);

		return VariableEffectsBuilder::visits() + ReadPoint::scanned() - $before; // @phpstan-ignore staticMethod.internalClass
	}

	/**
	 * @param array<Stmt> $ast
	 * @param list<ArrayDimFetch> $reads
	 * @return list<list<bool|string|null>>
	 */
	private static function answers(array $ast, array $reads): array
	{
		$answers = [];
		foreach ($reads as $read) {
			$receiver = $read->var;
			self::assertInstanceOf(Variable::class, $receiver);
			$name = $read->dim;
			self::assertInstanceOf(String_::class, $name);
			$registration = EventContextLocator::enclosingEventRegistration($ast, $read);
			$object = $registration === null ? null : $registration[1];
			$answers[] = [
				ReadPoint::addedBefore($ast, $read, $receiver, $name->value),
				ReadPoint::readBefore($ast, $read, static fn (Expr $expr): bool => $expr === $read),
				EventContextLocator::isInRuleCallback($ast, $read),
				EventContextLocator::enclosingEventName($ast, $read),
				$registration === null ? null : $registration[0],
				EventContextLocator::isInClosure($ast, $read),
				ReadPoint::aliasOf($ast, $read, $receiver) === null ? null : 'alias',
				$object === null ? null : (new Standard())->prettyPrintExpr($object),
			];
		}

		return $answers;
	}

	/**
	 * @return array{array<Stmt>, list<ArrayDimFetch>}
	 */
	private static function builder(int $controls): array
	{
		$code = "<?php\nnamespace App;\nuse Nette\\Application\\UI\\Form;\nfinal class Builder\n{\n\tpublic function create(): Form\n\t{\n"
			. "\t\t\$form = new Form();\n\t\t\$form->addText('c0');\n";
		for ($i = 1; $i < $controls; $i++) {
			$code .= "\t\t\$form->addText('c$i')->addConditionOn(\$form['c" . ($i - 1) . "'], Form::Filled)->setRequired();\n";
		}

		$code .= "\t\t\$form->onSuccess[] = function (Form \$f): void {\n";
		for ($i = 0; $i < $controls; $i += 4) {
			$code .= "\t\t\t\$f['c$i']->getValue();\n";
		}

		$code .= "\t\t};\n\t\treturn \$form;\n\t}\n}\n";

		$ast = (new ParserFactory())->createForNewestSupportedVersion()->parse($code) ?? [];
		$reads = (new NodeFinder())->findInstanceOf($ast, ArrayDimFetch::class);
		$reads = array_values(
			array_filter($reads, static fn (ArrayDimFetch $read): bool => $read->dim instanceof String_),
		);

		return [$ast, $reads];
	}

}
