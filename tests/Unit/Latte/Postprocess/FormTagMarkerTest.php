<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Postprocess;

use OriPhpstan\Nette\Latte\Postprocess\FormTagMarker;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function array_map;
use function str_replace;

final class FormTagMarkerTest extends BaseTestCase
{

	/**
	 * @param list<string|null> $expected
	 *
	 * @dataProvider provideShapes
	 */
	public function testAReferenceIsMarkedByWhatIsCalledOnIt(string $php, array $expected): void
	{
		$stmts = (new ParserFactory())->createForNewestSupportedVersion()
			->parse('<?php ' . str_replace('H::', '\\' . Helpers::class . '::', $php));
		self::assertNotNull($stmts);
		FormTagMarker::mark($stmts);

		self::assertSame($expected, array_map(
			static fn (StaticCall $call) => $call->getAttribute(FormTagMarker::TAG_ATTRIBUTE),
			(new NodeFinder())->findInstanceOf($stmts, StaticCall::class),
		));
	}

	/**
	 * @return iterable<string, array{string, list<string|null>}>
	 */
	public function provideShapes(): iterable
	{
		yield 'chained' => [
			'echo H::formField($n)->getControl(); echo $l = H::formField($n)->getLabel(); echo H::formField($n)->getError();',
			['input', 'label', 'inputError'],
		];

		yield 'an element' => [
			'echo ($e = H::formField($n)->getControlPart())->addAttributes([])->attributes(); echo $e->getHtml();',
			['name'],
		];

		yield 'a part' => [
			'echo H::formFieldPart($n)->getControlPart("a"); echo H::formFieldPart($n)->getLabelPart("a");',
			['input', 'label'],
		];

		yield 'of a variable' => [
			'$i = $_i = H::formField($n); echo $i->getControlPart()->attributes(); echo H::formInput($i)->getHtml();'
				. '$i = H::formField($n); $l = H::formLabel($i); echo $l->startTag();'
				. '$i = $_i = H::formField($n); echo H::formInput($i)->addAttributes([]);',
			['name', 'name', 'label', 'label', 'input', 'input'],
		];

		yield 'without a call' => ['$i = H::formField($n); $x->getControl(); A::formField($n)->getControl(); H::form("f");', [null, null, null]];
	}

}
