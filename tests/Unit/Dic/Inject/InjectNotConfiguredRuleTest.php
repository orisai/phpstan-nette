<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Dic\Inject;

use OriPhpstan\Nette\Dic\Inject\InjectDeclarationCollector;
use OriPhpstan\Nette\Dic\Inject\InjectInstantiationCollector;
use OriPhpstan\Nette\Dic\Inject\InjectNotConfiguredRule;
use Nette\Utils\FileSystem;
use PHPStan\Node\CollectedDataNode;
use PHPUnit\Framework\MockObject\Stub;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TrackingScope;
use function sprintf;
use function sys_get_temp_dir;
use function uniqid;

// The end-of-run judgement of InjectNotConfiguredRule over the collected facts: a member no creation sets is certain,
// one some creations miss is possible with those named, one of a class no container creates is possible only where
// first-party code creates an object of the class or a subclass, each with the fix.
final class InjectNotConfiguredRuleTest extends BaseTestCase
{

	private const FIX = 'Set inject: true on the service or its generated factory, or add %s with inject: true to the decorator'
		. ' section.';

	public function testTheTiersAndTheirTips(): void
	{
		$dir = sys_get_temp_dir() . '/' . uniqid('orisai-inject-rule-', true);
		foreach (['Plain', 'Partial', 'Unseen', 'Maker'] as $class) {
			FileSystem::write($dir . '/' . $class . '.php', '<?php');
		}

		try {
			$this->assertTiers($dir);
		} finally {
			FileSystem::delete($dir);
		}
	}

	private function assertTiers(string $p): void
	{
		$data = [
			$p . '/Plain.php' => [
				InjectDeclarationCollector::class => [
					['Plain', [['p', 'dep', 9, 'none', ["service 'plain' (web)"]]]],
				],
			],
			$p . '/Partial.php' => [
				InjectDeclarationCollector::class => [
					['Partial', [['m', 'injectPartial', 11, 'some', ["service 'again' (cli)", "service 'again' (web)"]]]],
				],
			],
			$p . '/Unseen.php' => [
				InjectDeclarationCollector::class => [
					['Unseen', [['p', 'dep', 9, 'unseen', []]]],
					['Nowhere', [['p', 'dep', 20, 'unseen', []]]],
				],
			],
			$p . '/Maker.php' => [
				InjectInstantiationCollector::class => [
					[['unseenchild', 'unseen'], 'Maker::make()', 7],
				],
			],
		];
		/** @var TrackingScope&Stub $scope */
		$scope = $this->createStub(TrackingScope::class);
		$errors = (new InjectNotConfiguredRule())->processNode(new CollectedDataNode($data, false), $scope);

		$actual = [];
		foreach ($errors as $error) {
			$actual[] = [$error->getFile(), $error->getLine(), $error->getIdentifier(), $error->getMessage(), $error->getTip()];
		}

		self::assertSame(
			[
				[
					$p . '/Partial.php',
					11,
					'orisai.nette.dic.possiblyInjectNotConfigured',
					'Method Partial::injectPartial() is marked to be injected, but some services of Partial may not be'
						. ' configured to inject.',
					"• Not injected by: service 'again' (cli), service 'again' (web).\n• " . sprintf(self::FIX, 'Partial'),
				],
				[
					$p . '/Plain.php',
					9,
					'orisai.nette.dic.injectNotConfigured',
					'Property Plain::$dep is marked to be injected, but no service of Plain is configured to inject.',
					"• Created without it by: service 'plain' (web).\n• " . sprintf(self::FIX, 'Plain'),
				],
				[
					$p . '/Unseen.php',
					9,
					'orisai.nette.dic.possiblyInjectNotConfigured',
					'Property Unseen::$dep is marked to be injected, but Unseen is created where nothing may inject it.',
					'• No analysed container creates Unseen; it is created at Maker::make() in ' . $p . '/Maker.php:7, where nothing'
						. " injects it.\n• " . sprintf(self::FIX, 'Unseen'),
				],
			],
			$actual,
		);
	}

}
