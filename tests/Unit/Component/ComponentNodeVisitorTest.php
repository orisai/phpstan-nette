<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component;

use OriPhpstan\Nette\Component\Access\JudgedReadNodeVisitor;
use OriPhpstan\Nette\Component\ComponentNodeVisitor;
use OriPhpstan\Nette\Component\DirectFactoryCallVisitor;
use OriPhpstan\Nette\Component\NullComparisonParentVisitor;
use OriPhpstan\Nette\Component\Shape\AskedReadNodeVisitor;
use OriPhpstan\Nette\Component\Shape\CaughtReadNodeVisitor;
use OriPhpstan\Nette\Component\Shape\ExistenceCheckMarkingNodeVisitor;
use OriPhpstan\Nette\Component\Shape\ReadFollowUpNodeVisitor;
use OriPhpstan\Nette\Component\StatementExpressionVisitor;
use OriPhpstan\Nette\Component\Tracing\AccessorCallVisitor;
use PhpParser\Node;
use PhpParser\NodeDumper;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor;
use PhpParser\ParserFactory;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function array_keys;
use function count;
use function get_class;
use function serialize;

final class ComponentNodeVisitorTest extends BaseTestCase
{

	private const CODE = <<<'PHP'
<?php
function plain($c, $n) {
	$c['a']->b; $c['a']?->b; $c['a']->b(); $c['a']?->b(); $c->getComponent('a')['b']; $c[$n];
	$x = $c['a'] ?? null; $x ??= $c['a']; $x = isset($c['a'], $c['a']['b']); $y = &$c['a'];
	if ($x = $c->getComponent('a', false)) {}
	if ($c?->getComponent('a', false) === null) {}
	empty($c['a']);
	$f = static function ($c) { return $c['a'] ?? $c['b']; };
	$g = fn ($c) => $c['a'];
	foreach ($c['a'] as $r) { unset($c['a']); }
}
class Some {
	function method($c) {
		try { $c['a']; try { $c['b']->x(); } finally { $c['a']; } } catch (\Throwable $e) { $c['a']; }
		Helpers::formField('a', $c); Helpers::formField('a', $c); parent::method($c['b']);
		new class { function inner($c) { $c['a']; $c['a']; } };
	}
}
function built($c, $d) {
	$c['a'] = $x = $this->createComponentA(); $c->addComponent($d, 'a'); $c?->offsetSet('a', $d);
	parent::addComponent($d, 'a'); is_callable($d->createComponentA());
	$d->getForm(); $d->form; $d?->getForm(); null === $d->getParent(); $d->lookup('x') !== null;
	$f = fn () => $d->getForm(); $g = function () use ($d) { $d->getForm(); }; $d->getForm();
}
class Hooked { public $x { get { return $this->getForm(); } set => $this->form; } }
$c['top']; $c['top'];
PHP;

	/**
	 * Each node has the marks the composed visitors give it on their own.
	 */
	public function testMarksAsTheComposedVisitors(): void
	{
		$apart = self::marked(
			new ExistenceCheckMarkingNodeVisitor(),
			new ReadFollowUpNodeVisitor(),
			new CaughtReadNodeVisitor(),
			new AskedReadNodeVisitor(),
			new AccessorCallVisitor(),
			new DirectFactoryCallVisitor(),
			new NullComparisonParentVisitor(),
			new StatementExpressionVisitor(),
			new JudgedReadNodeVisitor(),
		);

		self::assertSame($apart, self::marked(new ComponentNodeVisitor()));
		$names = [];
		foreach ($apart as [, $marks]) {
			$names += $marks;
		}

		self::assertGreaterThanOrEqual(9, count(array_keys($names)));
	}

	/**
	 * @return list<array{class-string<Node>, array<string, string>}>
	 */
	private static function marked(NodeVisitor ...$visitors): array
	{
		$stmts = (new ParserFactory())->createForNewestSupportedVersion()->parse(self::CODE);
		self::assertNotNull($stmts);
		$traverser = new NodeTraverser();
		foreach ($visitors as $visitor) {
			$traverser->addVisitor($visitor);
		}

		$traverser->traverse($stmts);
		$marked = [];
		foreach ((new NodeFinder())->find($stmts, static fn (): bool => true) as $node) {
			$marks = [];
			foreach ($node->getAttributes() as $name => $value) {
				if (!isset(['startLine' => true, 'endLine' => true][$name])) {
					$marks[$name] = $value instanceof Node ? (new NodeDumper())->dump($value) : serialize($value);
				}
			}

			$marked[] = [get_class($node), $marks];
		}

		return $marked;
	}

}
