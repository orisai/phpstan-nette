<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function dirname;

// The clone of a value typed as a final class whose constructor attaches a form is proven from the class and its
// ancestors in other files: an edit of an ancestor adding a removal, or of the class dropping `final`, re-analyses the
// clone, and the warm run reports what a cold run reports.
final class TypedCloneInvalidationTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/../Fixtures/invalidation.neon';

	private const FINDING = 'TypedConsumer.php:8 :: orisai.nette.forms.cloneNotSupported :: Cloning TypedHolding throws'
		. ' Nette\NotImplementedException: nette/forms does not support cloning a form or container.';

	public function testAnEditOfTheClassOrAnAncestorChangesTheClonesFinding(): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'component-inval-typed-clone',
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				self::CONFIG,
				$paths,
				$tmpDir,
			)->getConfigPath(),
		);

		try {
			$scenario->write('TypedBase.php', self::base(''));
			$scenario->write('TypedHolding.php', self::holding('final '));
			$scenario->write('TypedConsumer.php', self::consumer());
			self::assertSame(self::FINDING, $scenario->settle()->getErrorText());

			$scenario->write('TypedBase.php', self::base(self::removal()));
			$first = $scenario->run();
			self::assertTrue($first->isCacheRestored(), $first->getDiagnostics());
			$warm = $scenario->settle();
			self::assertSame('(no errors)', $warm->getErrorText());
			self::assertSame($warm->getErrorText(), $scenario->cold()->getErrorText());

			$scenario->write('TypedBase.php', self::base(''));
			$warm = $scenario->settle();
			self::assertSame(self::FINDING, $warm->getErrorText());
			self::assertSame($warm->getErrorText(), $scenario->cold()->getErrorText());

			$scenario->write('TypedHolding.php', self::holding(''));
			$warm = $scenario->settle();
			self::assertSame('(no errors)', $warm->getErrorText());
			self::assertSame($warm->getErrorText(), $scenario->cold()->getErrorText());
		} finally {
			$scenario->cleanup();
		}
	}

	private static function removal(): string
	{
		return <<<'PHP'

	public function drop(): void
	{
		unset($this['form']);
	}

PHP;
	}

	private static function base(string $members): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

abstract class TypedBase extends Control
{
$members
}

PHP;
	}

	private static function holding(string $modifier): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

use Nette\Application\UI\Form;

{$modifier}class TypedHolding extends TypedBase
{

	public function __construct()
	{
		\$this->addComponent(new Form(), 'form');
	}

}

PHP;
	}

	private static function consumer(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class TypedConsumer
{

	public function copy(TypedHolding $holding): TypedHolding
	{
		return clone $holding;
	}

}

PHP;
	}

}
