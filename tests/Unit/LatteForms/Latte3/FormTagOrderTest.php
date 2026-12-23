<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteForms\Latte3;

use OriPhpstan\Nette\Latte\Customs\EngineSource;
use OriPhpstan\Nette\Latte\Forms\ControlReference;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;
use function array_map;

final class FormTagOrderTest extends BaseTestCase
{

	public function testNIfsetGuardsTheNNameOpenedBeforeIt(): void
	{
		$harvester = TestAdapter::harvester(new EngineSource(null, __DIR__ . '/Fixtures/engine-loader.php'));
		$facts = TestAdapter::create($harvester)->extractFacts(
			"{form edit}<input n:name=\"a\" n:ifset=\"\$form['a']\"><input n:name=\"b\">{/form}",
			'template.latte',
		);

		self::assertSame(
			[['a', true], ['b', false]],
			array_map(
				static fn (ControlReference $reference): array => [$reference->getName(), $reference->isGuarded()],
				$facts->getFormSites()[0]->getReferences(),
			),
		);
	}

}
