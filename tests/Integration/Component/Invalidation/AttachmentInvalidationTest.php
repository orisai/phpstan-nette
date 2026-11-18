<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function dirname;

// The attachment of a component is traced into the methods of other files: an edit of such a body alone re-analyses
// the caller, and the warm run reports what a cold run reports.
final class AttachmentInvalidationTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/../Fixtures/invalidation.neon';

	private const FINDING = 'AttachConsumer.php:15 :: orisai.nette.component.unattachedParentAccess :: '
		. 'getForm() always throws Nette\InvalidStateException here.';

	public function testAnEditOfTheCalleeInAnotherFileChangesTheCallersFinding(): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'component-inval-callee',
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				self::CONFIG,
				$paths,
				$tmpDir,
			)->getConfigPath(),
		);

		try {
			$scenario->write('AttachHelper.php', self::helper("\t\t\$parent->addComponent(\$input, 'input');\n"));
			$scenario->write('AttachConsumer.php', self::consumer());
			self::assertSame('(no errors)', $scenario->settle()->getErrorText());

			$scenario->write('AttachHelper.php', self::helper("\t\t\$input->setRequired();\n"));
			$first = $scenario->run();
			self::assertTrue($first->isCacheRestored(), $first->getDiagnostics());
			self::assertSame(['AttachConsumer.php', 'AttachHelper.php'], $first->getAnalysedFiles());
			$warm = $scenario->settle();
			self::assertSame(self::FINDING, $warm->getErrorText());
			self::assertSame($warm->getErrorText(), $scenario->cold()->getErrorText());

			$scenario->write('AttachHelper.php', self::helper("\t\t\$parent->addComponent(\$input, 'input');\n"));
			$first = $scenario->run();
			self::assertSame(['AttachConsumer.php', 'AttachHelper.php'], $first->getAnalysedFiles());
			$warm = $scenario->settle();
			self::assertSame('(no errors)', $warm->getErrorText());
			self::assertSame($warm->getErrorText(), $scenario->cold()->getErrorText());
		} finally {
			$scenario->cleanup();
		}
	}

	private static function helper(string $body): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

use Nette\ComponentModel\IContainer;
use Nette\Forms\Controls\TextInput;

final class AttachHelper
{

	public static function prepare(IContainer \$parent, TextInput \$input): void
	{
$body	}

}

PHP;
	}

	private static function consumer(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Forms\Controls\TextInput;

final class AttachConsumer extends Control
{

	public function build(): void
	{
		$input = new TextInput();
		AttachHelper::prepare($this, $input);
		$input->setRequired();
		$input->setOption('x', 1);
		$input->getForm();
	}

}

PHP;
	}

}
