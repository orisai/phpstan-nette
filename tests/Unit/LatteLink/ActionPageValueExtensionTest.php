<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteLink;

use Nette\Application\UI\Presenter;
use OriPhpstan\Nette\LatteLink\ActionPageValueExtension;
use OriPhpstan\Nette\LatteLink\TemplateActionPages;
use PHPStan\Testing\PHPStanTestCase;
use stdClass;
use Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\PagesModule\PagePresenter;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

final class ActionPageValueExtensionTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testTheValueIsTheAnswer(): void
	{
		$pages = self::getContainer()->getService('orisai.nette.link.actionPages');
		self::assertInstanceOf(TemplateActionPages::class, $pages);
		$extension = new ActionPageValueExtension($pages);

		$key = ActionPageValueExtension::key(PagePresenter::class, 'Pages:Page', 'missing');
		self::assertSame($key, $extension->keyFromResultCache($extension->keyToResultCache($key)));
		self::assertSame('none', $extension->getValue($key));
		self::assertSame(
			'page',
			$extension->getValue(ActionPageValueExtension::key(PagePresenter::class, 'Pages:Page', 'shown')),
		);
		self::assertSame(
			'page',
			$extension->getValue(ActionPageValueExtension::key('Gone\MissingPresenter', 'Gone', 'missing')),
		);
		self::assertSame(
			'page',
			$extension->getValue(ActionPageValueExtension::key(stdClass::class, 'Std', 'missing')),
		);
		self::assertSame(
			'page',
			$extension->getValue(ActionPageValueExtension::key(Presenter::class, 'Ui', 'missing')),
		);
	}

	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/action-pages.neon'];
	}

}
