<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Rule;

use OriPhpstan\Nette\Latte\Rule\LatteProvenanceTipRule;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Name;
use PHPStan\Rules\FileRuleError;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Rules\TipRuleError;
use ReflectionMethod;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\RecordingDependencyTracker;

final class LatteFixStrippingRuleFileErrorTest extends BaseTestCase
{

	public function testFileRuleErrorIsPreservedInStrippedError(): void
	{
		$node = new ConstFetch(new Name('true'));
		$originalError = RuleErrorBuilder::message('Test message')
			->identifier('test.fileError')
			->file(__FILE__, 'Test file description')
			->tip('Test tip')
			->fixNode($node, static fn (): ConstFetch => new ConstFetch(new Name('false')))
			->build();

		$reflectionMethod = new ReflectionMethod(LatteProvenanceTipRule::class, 'rebuild');
		$reflectionMethod->setAccessible(true);

		/** @var IdentifierRuleError $strippedError */
		$strippedError = $reflectionMethod->invoke(null, $originalError, null, new RecordingDependencyTracker());

		self::assertInstanceOf(IdentifierRuleError::class, $strippedError);
		self::assertSame('Test message', $strippedError->getMessage());
		self::assertSame('test.fileError', $strippedError->getIdentifier());

		self::assertInstanceOf(FileRuleError::class, $strippedError);
		self::assertSame(__FILE__, $strippedError->getFile());
		self::assertSame('Test file description', $strippedError->getFileDescription());

		self::assertInstanceOf(TipRuleError::class, $strippedError);
		self::assertSame('Test tip', $strippedError->getTip());
	}

	public function testFileDependenciesMoveToTheScope(): void
	{
		$node = new ConstFetch(new Name('true'));
		// @phpstan-ignore method.deprecated
		$originalError = RuleErrorBuilder::message('Test message')
			->identifier('test.fileDependency')
			->fileDependency(__FILE__)
			->fixNode($node, static fn (): ConstFetch => new ConstFetch(new Name('false')))
			->build();

		$reflectionMethod = new ReflectionMethod(LatteProvenanceTipRule::class, 'rebuild');
		$reflectionMethod->setAccessible(true);

		$tracker = new RecordingDependencyTracker();
		$reflectionMethod->invoke(null, $originalError, null, $tracker);

		self::assertSame([__FILE__], $tracker->files);
	}

}
