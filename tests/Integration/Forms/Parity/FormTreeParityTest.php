<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Parity;

use Nette\Forms\Container;
use Nette\Forms\Controls\Checkbox;
use Nette\Forms\Controls\TextInput;
use Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures\ParityForms;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use function array_map;
use function get_class;

// nette/component-model 3.1+: getComponentTree() lists every descendant, a container's children after it.
final class FormTreeParityTest extends BaseTestCase
{

	public function testTheTreeHoldsEveryDescendant(): void
	{
		InstalledVersionsGuard::requireNetteLine('nette/component-model', '>=3.1');
		self::assertSame(
			[TextInput::class, Container::class, Checkbox::class],
			array_map(static fn (object $component): string => get_class($component), ParityForms::componentTree()),
		);
	}

}
