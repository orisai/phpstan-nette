<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteForms;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\LatteForms\FormMacroCollector;
use OriPhpstan\Nette\LatteForms\OpenedForms;
use OriPhpstan\Nette\LatteForms\OpenForms;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;
use function array_keys;

final class OpenFormsTest extends BaseTestCase
{

	public function testABlockOfATemplateReadWithoutItsIncludersHasNoKnownForm(): void
	{
		$directory = TempDirectory::path('open-forms');
		try {
			FileSystem::write($directory . '/panel.latte', '{block a}{input name}{/block}');
			$collector = new FormMacroCollector(new LatteUniverse([$directory], $directory), TestAdapter::accessor());
			$openings = (new OpenForms($collector, new FormShapeCache($directory . '/store')))->openingsOf(
				'panel.latte',
			);

			self::assertCount(1, $openings);
			self::assertNull($openings[0]['site']);
			self::assertSame([], $openings[0]['opened']->getForms());
			self::assertSame([OpenedForms::NO_RENDERER], array_keys($openings[0]['opened']->getUnknown()));
		} finally {
			FileSystem::delete($directory);
		}
	}

}
