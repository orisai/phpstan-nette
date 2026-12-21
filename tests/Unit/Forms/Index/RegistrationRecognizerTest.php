<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Index;

use OriPhpstan\Nette\Forms\Index\RegistrationRecognizer;
use PhpParser\Node;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function array_filter;
use function array_values;

final class RegistrationRecognizerTest extends BaseTestCase
{

	private const SAMPLE = <<<'PHP'
<?php
class Sample
{

	public function clickOnThis()
	{
		$this['send']->onClick[] = [$this, 'sent'];
	}

	public function clickOnRebound()
	{
		$form = new Form();
		$button = $form->addSubmit('a');
		$button = $form->addSubmit('b');
		$button->onClick[] = [$this, 'sent'];
	}

	public function clickOnCreated()
	{
		$button = new SubmitButton();
		$button->onClick[] = [$this, 'sent'];
	}

	public function clickOnChain()
	{
		$form = new Form();
		$button = $form->addContainer('c')->getComponent('s');
		$button->onClick[] = [$this, 'sent'];
	}

	public function clickOnOffsets()
	{
		$form = new Form();
		$form['c']['s']->onClick[] = [$this, 'sent'];
	}

}
PHP;

	public function testAClickReceiverRootsAtALocalBoundOnceToAnythingButAChain(): void
	{
		$recognizer = new RegistrationRecognizer();
		$roots = [
			'clickOnThis' => null,
			'clickOnRebound' => null,
			'clickOnCreated' => 'button',
			'clickOnChain' => 'form',
			'clickOnOffsets' => 'form',
		];
		foreach ($roots as $name => $root) {
			$method = $this->method($name);
			$assign = (new NodeFinder())->findFirst(
				$method,
				static fn (Node $node): bool => $node instanceof Assign && $node->var instanceof ArrayDimFetch,
			);
			self::assertInstanceOf(Assign::class, $assign);
			self::assertInstanceOf(ArrayDimFetch::class, $assign->var);
			self::assertInstanceOf(PropertyFetch::class, $assign->var->var);

			self::assertSame(
				$root,
				$recognizer->eventReceiverRoot($assign->var->var->var, $method, ['form' => true]),
				$name,
			);
		}
	}

	private function method(string $name): ClassMethod
	{
		$parser = (new ParserFactory())->createForNewestSupportedVersion();
		$stmts = $parser->parse(self::SAMPLE);
		self::assertNotNull($stmts);

		$methods = array_values(array_filter(
			(new NodeFinder())->findInstanceOf($stmts, ClassMethod::class),
			static fn (ClassMethod $m): bool => $m->name->toString() === $name,
		));
		$method = $methods[0] ?? null;
		self::assertInstanceOf(ClassMethod::class, $method);

		return $method;
	}

}
