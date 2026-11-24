<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteComponent;

use OriPhpstan\Nette\LatteComponent\TemplateComponentExistenceRule;
use PHPStan\Analyser\ScopeContext;
use PHPStan\Analyser\ScopeFactory;
use PHPStan\Node\FileNode;
use PHPStan\Testing\PHPStanTestCase;
use ReflectionProperty;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function dirname;

// A read is reported once per analysis of its template, however many contexts reach it; a process analysing the same
// template again (a test, the fixer) reports it again.
final class TemplateComponentExistenceRuleStateTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testEveryAnalysisOfAFileStartsWithNothingReported(): void
	{
		$rule = self::getContainer()->getByType(TemplateComponentExistenceRule::class);
		$reported = new ReflectionProperty(TemplateComponentExistenceRule::class, 'reported');
		$reported->setAccessible(true);
		$reported->setValue($rule, ["3\0control\0nope" => true]);
		$scope = self::getContainer()->getByType(ScopeFactory::class)->create(ScopeContext::create(__FILE__));

		self::assertSame([], $rule->processNode(new FileNode([]), $scope));
		self::assertSame([], $reported->getValue($rule));
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [dirname(__DIR__, 2) . '/Fixtures/Component/phpstan-typed-adds.neon'];
	}

}
