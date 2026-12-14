<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Parity;

use Nette\Forms\Controls\SubmitButton;
use Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures\ParityForms;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;

/** nette/forms 3.3's addSubmit() appends its third argument to the button's onClick. */
final class FormButtonsParityTest extends BaseTestCase
{

	public function testAddSubmitRegistersItsHandlerAsAClickHandler(): void
	{
		InstalledVersionsGuard::requireNetteLine('nette/forms', '^3.3');
		$handler = static function (SubmitButton $button): void {
		};

		$button = ParityForms::submitWithHandler($handler);

		self::assertSame([$handler], $button->onClick);
	}

}
