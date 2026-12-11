<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Graph;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use OriPhpstan\Nette\Forms\Graph\ClosureScope;
use OriPhpstan\Nette\Forms\Graph\FunctionNodes;
use OriPhpstan\Nette\Forms\Index\RegistrationRecognizer;
use PhpParser\Error;
use PhpParser\Node;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function dirname;
use function spl_object_id;

final class FunctionNodesTest extends BaseTestCase
{

	public function testTheWalkFindsWhatNodeFinderFindsInItsOrder(): void
	{
		$parser = (new ParserFactory())->createForHostVersion();
		$finder = new NodeFinder();
		$functions = 0;
		foreach (Finder::findFiles('*.php')->from(dirname(__DIR__, 3) . '/Integration/Forms') as $file) {
			try {
				$ast = $parser->parse(FileSystem::read((string) $file)) ?? [];
			} catch (Error $e) {
				continue;
			}

			foreach ($finder->findInstanceOf($ast, FunctionLike::class) as $function) {
				$stmts = $function->getStmts() ?? [];
				$nodes = new FunctionNodes($stmts);
				self::assertSame($finder->findInstanceOf($stmts, Assign::class), $nodes->assigns);
				self::assertSame(
					$finder->find($stmts, static fn (Node $n): bool => $n instanceof Assign || $n instanceof Foreach_),
					$nodes->assignsAndForeaches,
				);
				self::assertSame($finder->findInstanceOf($stmts, MethodCall::class), $nodes->methodCalls);
				self::assertSame($finder->findInstanceOf($stmts, CallLike::class), $nodes->callLikes);
				self::assertSame($finder->findInstanceOf($stmts, Return_::class), $nodes->returns);
				self::assertSame(self::innerIdsByNodeFinder($finder, $stmts), $nodes->innerIds);
				$functions++;
			}
		}

		self::assertGreaterThan(100, $functions);
	}

	public function testTheRecognitionsOfAMethodWalkItOnce(): void
	{
		$ast = (new ParserFactory())->createForHostVersion()->parse(<<<'PHP'
<?php
class C
{
	public function createComponentForm($form)
	{
		$form = new Form();
		$form->onSuccess[] = [$this, 'saved'];
		$f = fn () => $form->addText('a');
		$this->helper($form);

		return $form;
	}
}
PHP) ?? [];
		$method = (new NodeFinder())->findFirstInstanceOf($ast, ClassMethod::class);
		self::assertNotNull($method);
		$counted = new CountingNode();
		$method->stmts[] = $counted;

		$recognizer = new RegistrationRecognizer();
		foreach ($recognizer->returnedVariableNames($method) as $name => $true) {
			$recognizer->eventRegistrations($method, 'C', $name);
		}

		$recognizer->arrayCallableRegistrations($method, 'C');
		$recognizer->passThroughEdges($method, 'C');
		$recognizer->componentMutations($method, 'C', []);
		$recognizer->paramMutations($method, 'C');
		self::assertSame(1, $counted->walks);

		$closure = new Closure(['stmts' => [$inner = new CountingNode()]]);
		self::assertSame([spl_object_id($inner) => true], ClosureScope::innerNodeIds([$closure]));
		self::assertSame(1, $inner->walks);
	}

	/**
	 * @param array<Node> $stmts
	 * @return array<int, true>
	 */
	private static function innerIdsByNodeFinder(NodeFinder $finder, array $stmts): array
	{
		$ids = [];
		foreach ($finder->find(
			$stmts,
			static fn (Node $n): bool => $n instanceof Closure || $n instanceof ArrowFunction,
		) as $fnNode) {
			foreach ($finder->findInstanceOf([$fnNode], Node::class) as $inner) {
				if ($inner !== $fnNode) {
					$ids[spl_object_id($inner)] = true;
				}
			}
		}

		return $ids;
	}

}
