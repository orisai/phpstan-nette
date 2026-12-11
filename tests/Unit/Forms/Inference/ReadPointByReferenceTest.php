<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Rule\Effects\ScopedBodies;
use OriPhpstan\Nette\Forms\Rule\ReadPoint;
use OriPhpstan\Trace\Facts\ScopePass;
use OriPhpstan\Trace\Facts\VariableEffects;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

// A variable passed by reference between an add and a read may be written by the call: at the syntax tier every
// variable argument may be, at the scope tier of the body's whole-body pass only those a by-reference parameter takes
// (Fixtures/Rule/ReadPointEffects.php). Without the scope tier (the read point's other callers) by-reference arguments
// are not asked.
final class ReadPointByReferenceTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const FILE = __DIR__ . '/Fixtures/Rule/ReadPointEffects.php';

	public static function setUpBeforeClass(): void
	{
		parent::setUpBeforeClass();
		require_once self::FILE;
	}

	public function testOnlyAByReferenceParameterBetweenTheAddAndTheReadEndsTheProof(): void
	{
		[$stmts, $reads] = $this->parse();
		$scoped = self::getContainer()->getService('orisai.nette.forms.scopedBodies');
		self::assertInstanceOf(ScopedBodies::class, $scoped);
		$scopeTier = static fn (VariableEffects $body, ?ClassLike $class, ?string $context): bool => $scoped->complete(
			self::FILE,
			$body,
			$class,
		);
		$syntaxTier = static fn (): bool => false;

		$answers = [];
		foreach (['c', 'fill', 'value'] as $name) {
			$read = $reads[$name];
			$answers[$name] = [
				ReadPoint::addedBefore($stmts, $read, $read->var, $name),
				ReadPoint::addedBefore($stmts, $read, $read->var, $name, $syntaxTier),
			];
		}

		$passes = ScopePass::passes();
		foreach (['c', 'fill', 'value'] as $name) {
			$read = $reads[$name];
			$answers[$name][] = ReadPoint::addedBefore($stmts, $read, $read->var, $name, $scopeTier);
			$answers[$name][] = ReadPoint::addedBefore($stmts, $read, $read->var, $name, $scopeTier);
		}

		self::assertSame([
			'c' => [true, false, false, false],
			'fill' => [true, false, false, false],
			'value' => [true, false, true, true],
		], $answers);
		self::assertSame(3, ScopePass::passes() - $passes);
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/phpstan-test.neon'];
	}

	/**
	 * @return array{array<Stmt>, array<string, ArrayDimFetch>}
	 */
	private function parse(): array
	{
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		self::assertInstanceOf(Parser::class, $parser);
		$stmts = $parser->parseFile(self::FILE);
		$reads = [];
		foreach ((new NodeFinder())->findInstanceOf($stmts, ArrayDimFetch::class) as $fetch) {
			if ($fetch->dim instanceof String_) {
				$reads[$fetch->dim->value] = $fetch;
			}
		}

		return [$stmts, $reads];
	}

}
