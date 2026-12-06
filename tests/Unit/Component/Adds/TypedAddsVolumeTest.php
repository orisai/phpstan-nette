<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Adds;

use OriPhpstan\Nette\Component\Adds\TypedAddsCollector;
use OriPhpstan\Nette\Component\Adds\TypedAddsSiteCollector;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function dirname;
use function glob;

/**
 * @extends RuleTestCase<TypedAddsVolumeRule>
 */
final class TypedAddsVolumeTest extends RuleTestCase
{

	use VersionGroupGate;

	private const Fixtures = __DIR__ . '/../../../Doubles/Component/TypedAdds';

	protected function getRule(): Rule
	{
		return new TypedAddsVolumeRule();
	}

	protected function getCollectors(): array
	{
		return [
			self::getContainer()->getByType(TypedAddsCollector::class),
			self::getContainer()->getByType(TypedAddsSiteCollector::class),
		];
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [dirname(__DIR__, 3) . '/Fixtures/Component/phpstan-typed-adds.neon'];
	}

	public function testAFileSendsOnlyWhatMayGiveAReason(): void
	{
		$files = glob(self::Fixtures . '/*.php');
		self::assertNotFalse($files);
		$this->analyse($files, [
			['TypedAddsControl.php: 8 facts, 19 types, TypedAddsControl()', -1],
			['TypedAddsHandler.php: 12 facts, 24 types, TypedAddsHandler()', -1],
			['TypedAddsInput.php: 0 facts, 0 types, TypedAddsInput()', -1],
			['TypedAddsPresenter.php: 0 facts, 0 types, TypedAddsPresenter()', -1],
			['TypedAddsService.php: 0 facts, 0 types, TypedAddsService()', -1],
			['typed-included.php: nothing', -1],
			['typed-script.php: 0 facts, 0 types, ', -1],
		]);
	}

}
