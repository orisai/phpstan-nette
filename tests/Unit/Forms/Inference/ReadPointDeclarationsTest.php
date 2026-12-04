<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Inference\EventContextLocator;
use OriPhpstan\Nette\Forms\Rule\ReadPoint;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

// The closures of constant expressions (PHP 8.5) are declarations of the tracing core: a read in one is located in that
// closure, by the event locator and by the read point, whose statements before the read are the closure's own.
final class ReadPointDeclarationsTest extends BaseTestCase
{

	private const CODE = <<<'PHP'
<?php
namespace App;
use Closure;
use Nette\Application\UI\Form;
final class Defaults
{
	public Closure $build = static function (Form $form): void {
		$form->addText('a');
		$form['a']->setRequired();
		$form->onSuccess[] = static function (Form $sent): void {
			$sent['inner']->getValue();
		};
	};

	public function method(
		Closure $build = static function (Form $form): void {
			$form->addText('b');
			$form['b']->setRequired();
		}
	): void
	{
	}
}
PHP;

	public function testAReadInAPropertyDefaultClosure(): void
	{
		[$ast, $reads] = self::parse();
		$read = $reads['a'];

		$closure = EventContextLocator::innermostClosure($ast, $read);
		self::assertInstanceOf(Closure::class, $closure);
		self::assertSame(7, $closure->getStartLine());
		self::assertNull(EventContextLocator::enclosingEventName($ast, $read));
		self::assertFalse(EventContextLocator::isInRuleCallback($ast, $read));
		self::assertSame('onSuccess', EventContextLocator::enclosingEventName($ast, $reads['inner']));

		self::assertFalse(ReadPoint::addedBefore($ast, $read, $read->var, 'a'));
		self::assertTrue(ReadPoint::addedBefore($closure->stmts, $read, $read->var, 'a'));
		self::assertNull(ReadPoint::aliasOf($ast, $read, self::variable($read)));
	}

	public function testAReadInAParameterDefaultClosure(): void
	{
		[$ast, $reads] = self::parse();
		$read = $reads['b'];

		$closure = EventContextLocator::innermostClosure($ast, $read);
		self::assertInstanceOf(Closure::class, $closure);
		self::assertSame(16, $closure->getStartLine());
		self::assertNull(EventContextLocator::enclosingEventName($ast, $read));

		self::assertFalse(ReadPoint::addedBefore($ast, $read, $read->var, 'b'));
		self::assertTrue(ReadPoint::addedBefore($closure->stmts, $read, $read->var, 'b'));
	}

	public function testAReadBeforeInTheClosureIsAReadBefore(): void
	{
		[$ast, $reads] = self::parse();
		$first = $reads['a'];
		$inner = $reads['inner'];

		self::assertTrue(ReadPoint::readBefore($ast, $inner, static fn (Expr $expr): bool => $expr === $first));
		self::assertFalse(ReadPoint::readBefore($ast, $first, static fn (Expr $expr): bool => $expr === $inner));
		self::assertFalse(ReadPoint::readBefore($ast, $reads['b'], static fn (Expr $expr): bool => $expr === $first));
	}

	/**
	 * @return array{array<Stmt>, array<string, ArrayDimFetch>}
	 */
	private static function parse(): array
	{
		$ast = (new ParserFactory())->createForNewestSupportedVersion()->parse(self::CODE) ?? [];
		$reads = [];
		foreach ((new NodeFinder())->findInstanceOf($ast, ArrayDimFetch::class) as $read) {
			if ($read->dim instanceof String_) {
				$reads[$read->dim->value] = $read;
			}
		}

		return [$ast, $reads];
	}

	private static function variable(ArrayDimFetch $read): Variable
	{
		self::assertInstanceOf(Variable::class, $read->var);

		return $read->var;
	}

}
