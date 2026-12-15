<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Rule;

use OriPhpstan\Nette\Latte\Rule\PathVariableIgnoreExtension;
use OriPhpstan\Nette\Latte\Rule\PathVariableRule;
use OriPhpstan\Nette\Latte\Runtime\PathVariables;
use PhpParser\Node\Expr\Variable;
use PHPStan\Analyser\CollectedDataEmitter;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\NodeCallbackInvoker;
use PHPStan\Analyser\Scope;
use PHPStan\TrinaryLogic;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\Type;
use PHPUnit\Framework\MockObject\Stub;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TrackingScope;

final class PathVariableRuleTest extends BaseTestCase
{

	/** Each context of a template is a clone of its body: a read reports once per file. */
	public function testARepeatedReadOfOneFileReportsOnce(): void
	{
		$rule = new PathVariableRule();
		$node = new Variable('title', ['startLine' => 3]);

		self::assertCount(1, $rule->processNode($node, $this->maybeDefinedScope('a.latte')));
		self::assertSame([], $rule->processNode($node, $this->maybeDefinedScope('a.latte')));
		self::assertCount(1, $rule->processNode($node, $this->maybeDefinedScope('b.latte')));
	}

	public function testAVariableOfADynamicNameHasNoVerdict(): void
	{
		self::assertNull(PathVariableIgnoreExtension::verdict(
			new Variable(new Variable('name')),
			$this->maybeDefinedScope('a.latte'),
		));
	}

	/**
	 * @return Scope&CollectedDataEmitter&DependencyTracker&NodeCallbackInvoker
	 */
	private function maybeDefinedScope(string $file): Scope
	{
		/** @var TrackingScope&Stub $scope */
		$scope = $this->createStub(TrackingScope::class);
		$scope->method('getFile')->willReturn($file);
		$scope->method('isInExpressionAssign')->willReturn(false);
		$scope->method('isUndefinedExpressionAllowed')->willReturn(false);
		$scope->method('hasVariableType')->willReturnCallback(
			static fn (string $name): TrinaryLogic => $name === 'title'
				? TrinaryLogic::createMaybe()
				: TrinaryLogic::createFromBoolean($name === PathVariables::MAYBE_PREFIX . 'title'),
		);
		$scope->method('getVariableType')->willReturnCallback(
			static fn (string $name): Type => new ConstantStringType('assigned in actionEdit() only'),
		);

		return $scope;
	}

}
