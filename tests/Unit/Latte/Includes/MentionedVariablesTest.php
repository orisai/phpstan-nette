<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Includes;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\MentionedVariables;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;

final class MentionedVariablesTest extends BaseTestCase
{

	public function testAMissingIncludeTargetMentionsNothing(): void
	{
		$dir = TempDirectory::path('latte-mentioned-variables');
		FileSystem::write($dir . '/page.latte', "{\$title}\n{include 'missing.latte'}\n");

		try {
			$universe = new LatteUniverse([$dir], $dir);
			$mentioned = new MentionedVariables(new TemplateEdgeIndex($universe, TestAdapter::accessor()), $universe);

			self::assertSame(['title' => true], $mentioned->forTemplate('page.latte'));
			self::assertSame(['title' => true], $mentioned->forTemplate('page.latte'));
		} finally {
			FileSystem::delete($dir);
		}
	}

}
