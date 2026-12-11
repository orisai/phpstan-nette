<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Rule\Effects\ScopedBodies;
use OriPhpstan\Nette\Forms\Rule\ReadPoint;
use OriPhpstan\Trace\Facts\ScopePass;
use OriPhpstan\Trace\Facts\VariableEffects;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\ReadPointTraitByReference;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\ReadPointTraitByValue;

// A trait method's read is answered in the class using it: the scope tier of the walk for that class alone
// (ScopeFacts::inContext()), so a call taking the form by reference in one using class does not end the proof in the
// other; without the class the trait method answers at the syntax tier (every variable argument may be written).
final class ReadPointTraitContextTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const FILE = __DIR__ . '/Fixtures/Rule/ReadPointFilledForm.php';

	public function testATraitMethodsReadIsAnsweredInTheUsingClass(): void
	{
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		self::assertInstanceOf(Parser::class, $parser);
		$stmts = $parser->parseFile(self::FILE);
		$read = null;
		foreach ((new NodeFinder())->findInstanceOf($stmts, ArrayDimFetch::class) as $fetch) {
			if ($fetch->dim instanceof String_ && $fetch->dim->value === 't') {
				$read = $fetch;
			}
		}

		self::assertNotNull($read);
		$scoped = self::getContainer()->getService('orisai.nette.forms.scopedBodies');
		self::assertInstanceOf(ScopedBodies::class, $scoped);
		$scopeTier = static fn (VariableEffects $body, ?ClassLike $class, ?string $context): bool => $scoped->complete(
			self::FILE,
			$body,
			$class,
			$context,
		);

		$passes = ScopePass::passes();
		$answers = [];
		foreach ([null, ReadPointTraitByValue::class, ReadPointTraitByReference::class, ReadPointTraitByValue::class] as $class) {
			$answers[] = ReadPoint::addedBefore($stmts, $read, $read->var, 't', $scopeTier, null, $class);
		}

		self::assertSame([false, true, false, true], $answers);
		self::assertSame(2, ScopePass::passes() - $passes);
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/phpstan-test.neon'];
	}

}
