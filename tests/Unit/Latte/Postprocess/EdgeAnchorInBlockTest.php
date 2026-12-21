<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Postprocess;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Compile\TemplateClassName;
use OriPhpstan\Nette\Latte\Includes\TemplateContext;
use PhpParser\Node;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\NodeFinder;
use PhpParser\PrettyPrinter\Standard;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\PipelineFactory;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;

/**
 * A file include inside a block has its edge anchor right before its statement in the block's own method, on every
 * Latte line.
 */
final class EdgeAnchorInBlockTest extends BaseTestCase
{

	public function testFileIncludeInsideBlockIsAnchoredBeforeItsOwnStatement(): void
	{
		$projectRoot = $this->project("{\$user}\n");

		try {
			$context = PipelineFactory::createContextResolver($projectRoot)->contextFor('includer.latte');
			[$class, $anchors] = $this->processWith($projectRoot, $context);

			self::assertCount(1, $anchors);
			[$methodName, $anchor] = $anchors[0];
			self::assertSame('blockContent', $methodName);
			$key = $anchor->args[0]->value ?? null;
			self::assertInstanceOf(String_::class, $key);
			self::assertSame('includer.latte#4#x.latte', $key->value);

			$body = $this->blockContent($class)->stmts ?? [];
			self::assertInstanceOf(Expression::class, $body[0]);
			self::assertSame($anchor, $body[0]->expr);
			self::assertStringContainsString(
				"createTemplate('x.latte'",
				(new Standard())->prettyPrint([$body[1]]),
			);
		} finally {
			FileSystem::delete($projectRoot);
		}
	}

	/** A variable the include sites pass with different types still gets the anchor inside the block method. */
	public function testAJoinedVariableStillAnchorsInsideTheBlockMethod(): void
	{
		$projectRoot = $this->project("{\$user}\n");

		try {
			$context = new TemplateContext(['user' => 'int|string'], [], [], [], [], null, ['user' => true]);
			[, $anchors] = $this->processWith($projectRoot, $context);

			self::assertCount(1, $anchors);
			self::assertSame('blockContent', $anchors[0][0]);
		} finally {
			FileSystem::delete($projectRoot);
		}
	}

	private function project(string $target, string $include = "{include 'x.latte'}"): string
	{
		$projectRoot = TempDirectory::path('latte-edge-anchor-block');
		FileSystem::write(
			$projectRoot . '/includer.latte',
			"{varType string \$user}\n{block title}T{/block}\n{block content}\n\t" . $include . "\n{/block}\n",
		);
		FileSystem::write($projectRoot . '/x.latte', $target);

		return $projectRoot;
	}

	/**
	 * @return array{Class_, list<array{string, StaticCall}>}
	 */
	private function processWith(string $projectRoot, TemplateContext $context): array
	{
		$edgeIndex = PipelineFactory::createTemplateEdgeIndex($projectRoot);
		$edgeIndex->outgoingSites('includer.latte');
		$source = FileSystem::read($projectRoot . '/includer.latte');
		$compiled = TestAdapter::create()->compile(
			$source,
			TemplateClassName::forPath('includer.latte'),
			'includer.latte',
		);
		$stmts = PipelineFactory::create($projectRoot)->process(
			$compiled->getResult(),
			$compiled->getFacts()->getDeclarations(),
			$context,
			'includer.latte',
		);

		$class = (new NodeFinder())->findFirstInstanceOf($stmts, Class_::class);
		self::assertInstanceOf(Class_::class, $class);

		$anchors = [];
		foreach ($class->stmts as $method) {
			if (!$method instanceof ClassMethod) {
				continue;
			}

			foreach ((new NodeFinder())->findInstanceOf($method, StaticCall::class) as $call) {
				if ($call->name instanceof Node\Identifier && $call->name->toString() === 'edgeScope') {
					$anchors[] = [$method->name->toString(), $call];
				}
			}
		}

		return [$class, $anchors];
	}

	private function blockContent(Class_ $class): ClassMethod
	{
		foreach ($class->stmts as $method) {
			if ($method instanceof ClassMethod && $method->name->toString() === 'blockContent') {
				return $method;
			}
		}

		self::fail('blockContent method missing');
	}

}
