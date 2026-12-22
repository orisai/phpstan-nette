<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function dirname;

/**
 * The attachment of a component is traced into the methods of other files: an edit of such a body, a method added or
 * deleted and a file deleted or restored re-analyse the caller, warm as cold.
 */
final class AttachmentInvalidationTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/../Fixtures/invalidation.neon';

	private const FINDING = 'AttachConsumer.php:15 :: orisai.nette.component.unattachedParentAccess :: '
		. 'getForm() always throws Nette\InvalidStateException here.';

	private const HELPER_MISSING = 'AttachConsumer.php:12 :: class.notFound :: '
		. 'Call to static method prepare() on an unknown class AttachHelper.' . "\n"
		. 'AttachConsumer.php:15 :: orisai.nette.component.possiblyUnattachedParentAccess :: '
		. 'getForm() may throw Nette\InvalidStateException here.';

	public function testAnEditOfTheCalleeInAnotherFileChangesTheCallersFinding(): void
	{
		$scenario = $this->scenario('component-inval-callee');

		try {
			$scenario->write('AttachHelper.php', self::helper("\t\t\$parent->addComponent(\$input, 'input');\n"));
			$scenario->write('AttachConsumer.php', self::consumer());
			self::assertSame('(no errors)', $scenario->settle()->getErrorText());

			$scenario->write('AttachHelper.php', self::helper("\t\t\$input->setRequired();\n"));
			$this->assertReanalysed($scenario, ['AttachConsumer.php', 'AttachHelper.php'], self::FINDING);

			$scenario->write('AttachHelper.php', self::helper("\t\t\$parent->addComponent(\$input, 'input');\n"));
			$this->assertReanalysed($scenario, ['AttachConsumer.php', 'AttachHelper.php'], '(no errors)');
		} finally {
			$scenario->cleanup();
		}
	}

	/** A method added between the consumer and the helper it inherits runs in place of it, and no longer once deleted. */
	public function testAnAddedAndADeletedHelperMethodChangeTheCallersFinding(): void
	{
		$scenario = $this->scenario('component-inval-method');
		$attaching = "\tprotected function prepare(TextInput \$input): void\n\t{\n\t\t\$this->addComponent(\$input, 'input');\n\t}\n\n";

		try {
			$scenario->write('AttachBase.php', self::controlClass(
				'abstract class AttachBase extends Control',
				"\tprotected function prepare(TextInput \$input): void\n\t{\n\t\t\$input->setRequired();\n\t}\n\n",
			));
			$scenario->write(
				'AttachMiddle.php',
				self::controlClass('abstract class AttachMiddle extends AttachBase', ''),
			);
			$scenario->write('AttachConsumer.php', self::inheritingConsumer());
			self::assertSame(self::FINDING, $scenario->settle()->getErrorText());

			$scenario->write(
				'AttachMiddle.php',
				self::controlClass('abstract class AttachMiddle extends AttachBase', $attaching),
			);
			$this->assertReanalysed($scenario, ['AttachConsumer.php', 'AttachMiddle.php'], '(no errors)');

			$scenario->write(
				'AttachMiddle.php',
				self::controlClass('abstract class AttachMiddle extends AttachBase', ''),
			);
			$this->assertReanalysed($scenario, ['AttachConsumer.php', 'AttachMiddle.php'], self::FINDING);
		} finally {
			$scenario->cleanup();
		}
	}

	/** A call of a helper that does not exist is a call the trace does not read; the file declaring it settles it. */
	public function testADeletedAndARestoredHelperFileChangeTheCallersFinding(): void
	{
		$scenario = $this->scenario('component-inval-file');

		try {
			$scenario->write('AttachHelper.php', self::helper("\t\t\$input->setRequired();\n"));
			$scenario->write('AttachConsumer.php', self::consumer());
			self::assertSame(self::FINDING, $scenario->settle()->getErrorText());

			$scenario->delete('AttachHelper.php');
			$this->assertReanalysed($scenario, ['AttachConsumer.php'], self::HELPER_MISSING);

			$scenario->write('AttachHelper.php', self::helper("\t\t\$parent->addComponent(\$input, 'input');\n"));
			$this->assertReanalysed($scenario, ['AttachConsumer.php', 'AttachHelper.php'], '(no errors)');
		} finally {
			$scenario->cleanup();
		}
	}

	/**
	 * @param list<string> $analysed
	 */
	private function assertReanalysed(InvalidationScenario $scenario, array $analysed, string $findings): void
	{
		$first = $scenario->run();
		self::assertTrue($first->isCacheRestored(), $first->getDiagnostics());
		self::assertSame($analysed, $first->getAnalysedFiles());
		$warm = $scenario->settle();
		self::assertSame($findings, $warm->getErrorText());
		self::assertSame($warm->getErrorText(), $scenario->cold()->getErrorText());
	}

	private function scenario(string $name): InvalidationScenario
	{
		return InvalidationScenario::create(
			dirname(__DIR__, 4),
			$name,
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				self::CONFIG,
				$paths,
				$tmpDir,
			)->getConfigPath(),
		);
	}

	private static function controlClass(string $declaration, string $members): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Forms\Controls\TextInput;

$declaration
{

$members}

PHP;
	}

	private static function inheritingConsumer(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Forms\Controls\TextInput;

final class AttachConsumer extends AttachMiddle
{

	public function build(): void
	{
		$input = new TextInput();

		$this->prepare($input);
		$input->setRequired();
		$input->setOption('x', 1);
		$input->getForm();
	}

}

PHP;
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
