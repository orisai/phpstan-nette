<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Adds;

use OriPhpstan\Nette\Component\Adds\AddContext;
use OriPhpstan\Nette\Component\Adds\ComponentAddExtractor;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\ClassMethod;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\FreedIds;
use function gc_collect_cycles;
use function spl_object_id;

// The walk makes a context per body and drops one it did not memoise after the body: a context whose evidence was asked
// stays alive for the walk, so none made later takes its identity and its evidence.
final class ComponentAddExtractorIdentityTest extends BaseTestCase
{

	public function testAContextWhoseEvidenceWasAskedKeepsItsIdentityForTheWalk(): void
	{
		$extractor = new ComponentAddExtractor();
		$typed = new ClassMethod(new Identifier('typed'), [
			'params' => [new Param(new Variable('form'), null, new Name('Form'))],
			'stmts' => [],
		]);
		$untyped = new ClassMethod(new Identifier('untyped'), ['stmts' => []]);
		$probe = static fn (): AddContext => new AddContext('Probe', true, false, 'untyped', $untyped, []);

		$context = new AddContext('Holder', true, false, 'typed', $typed, []);
		$id = spl_object_id($context);
		self::assertSame('tForm', (fn (): string => $this->evidenceOf($context))->call($extractor));
		unset($context);
		gc_collect_cycles();

		self::assertNull(FreedIds::takenBy($id, $probe));
	}

}
