<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use function is_file;

/**
 * A control base whose locator derives the templates-subdir path, falls back to a fixed shared template when that is no
 * file, then to the derived path.
 */
abstract class FixtureFallbackControlBase extends FixtureTemplatesPathControlBase
{

	protected function getTemplateFilePath(): string
	{
		$file = parent::getTemplateFilePath();
		if (is_file($file)) {
			return $file;
		}

		$tmpFile = __DIR__ . '/templates/@fixtureShared.latte';
		if (is_file($tmpFile)) {
			return $tmpFile;
		}

		return $file;
	}

}
