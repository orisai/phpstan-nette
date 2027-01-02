<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Integration\Latte\Locator\GridTemplateLocator;
use Tests\OriPhpstan\Nette\Integration\Latte\Locator\MailTemplateLocator;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function in_array;
use function sort;
use function str_replace;

/**
 * A template locator an application registers tells the tracer which templates a library call renders, and what it
 * cannot locate is reported.
 */
final class TemplateLocatorSpawnTest extends BaseTestCase
{

	private const UNRELATED_IDENTIFIERS = [
		'orisai.nette.containerLoader.missingService',
		'method.dynamicName',
		'deadCode.unreachable',
		'shipmonk.deadMethod',
		'shipmonk.deadProperty.neverRead',
		'missingType.iterableValue',
	];

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('template-locator');
		$this->project->write('vendorlike/Postman.php', <<<'PHP'
<?php declare(strict_types = 1);

namespace Vendorlike\Mail;

final class Postman
{

	public const TEMPLATE_VARIABLES = ['brand'];

	/**
	 * @param array<string, mixed> $params
	 */
	public function createMessage(string $name, array $params): string
	{
		return $name . count($params);
	}

	public function createRaw(string $name, array $params = []): string
	{
		return $name . count($params);
	}

}

PHP);
		$this->project->write('vendorlike/DataGrid.php', <<<'PHP'
<?php declare(strict_types = 1);

namespace Vendorlike\Grid;

class DataGrid
{

	public function setTemplateFile(string $file): void
	{
	}

	public function setItemsDetail(string $file): ItemDetail
	{
		return new ItemDetail($file);
	}

}

class ItemDetail
{

	public function __construct(string $file)
	{
	}

	/**
	 * @param array<string, mixed> $parameters
	 */
	public function setTemplateParameters(array $parameters): self
	{
		return $this;
	}

}

PHP);
		$this->project->write('vendorlike/HttpClient.php', <<<'PHP'
<?php declare(strict_types = 1);

namespace Vendorlike\Http;

final class HttpClient
{

	public static function create(): self
	{
		return new self();
	}

}

PHP);
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testLocatedTemplatesAreRenderedWithTheCallsParameters(): void
	{
		$this->project->write('src/Notifier.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Notifier
{

	private const RESET = 'reset';

	private Vendorlike\Mail\Postman $mails;

	public function __construct(Vendorlike\Mail\Postman $mails)
	{
		$this->mails = $mails;
	}

	public function welcome(string $name): string
	{
		return $this->mails->createMessage('welcome', ['name' => $name]);
	}

	public function reset(): string
	{
		return $this->mails->createMessage(self::RESET, ['token' => 1]);
	}

	public function missing(): string
	{
		return $this->mails->createMessage('gone', []);
	}

	public function any(string $template): string
	{
		return $this->mails->createMessage($template, ['name' => 'x']);
	}

	public function raw(): string
	{
		return $this->mails->createRaw('welcome');
	}

	public function client(): Vendorlike\Http\HttpClient
	{
		$client = Vendorlike\Http\HttpClient::create();

		return $client;
	}

}

PHP);
		$this->project->write('src/mail/welcome.latte', "{\$name->x}{\$brand}{\$baseUrl}\n");
		$this->project->write('src/mail/reset.latte', "{\$token->x}{\$name}\n");
		$this->project->write('src/mail/lonely.latte', "{\$lonely}\n");

		self::assertSame(
			[
				"Notifier.php:27 orisai.nette.latte.templateMissing Template file 'src/mail/gone.latte' does not exist. | Located by template locator "
					. MailTemplateLocator::class . ' for Vendorlike\\Mail\\Postman::createMessage().',
				'Notifier.php:3 orisai.nette.latte.fileDiscoveryOpaque Template file discovery is opaque. | template locator '
					. MailTemplateLocator::class . ' for Vendorlike\\Mail\\Postman::createRaw() could not locate the template of the call.',
				'mail/lonely.latte:1 variable.undefined Variable $lonely might not be defined. | Only Notifier::any(), naming no file of its own, reaches this template, so its other renderers are not known.',
				'mail/reset.latte:1 property.nonObject Cannot access property $x on int.',
				'mail/reset.latte:1 variable.undefined Variable $name might not be defined. | It is assigned when Notifier::any() renders this template, but not when Notifier::reset() does.',
				'mail/reset.latte:1 variable.undefined Variable $token might not be defined. | It is assigned when Notifier::reset() renders this template, but not when Notifier::any() does.',
				'mail/welcome.latte:1 property.nonObject Cannot access property $x on string.',
			],
			$this->analyse(),
		);
	}

	public function testACallOnAClonedReceiverAndANameOfSeveralConstantStringsAreLocated(): void
	{
		$this->project->write('src/Sender.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Sender
{

	private Vendorlike\Mail\Postman $mails;

	public function __construct(Vendorlike\Mail\Postman $mails)
	{
		$this->mails = $mails;
	}

	public function cloned(): string
	{
		$mails = clone $this->mails;

		return $mails->createMessage('cloned', ['count' => 1]);
	}

	public function either(bool $first): string
	{
		return $this->mails->createMessage($first ? 'first' : 'second', ['count' => 1]);
	}

}

PHP);
		foreach (['cloned', 'first', 'second'] as $name) {
			$this->project->write("src/mail/$name.latte", "{\$count->x}{\$brand}{\$unset}\n");
		}

		self::assertSame(
			[
				'mail/cloned.latte:1 property.nonObject Cannot access property $x on int.',
				'mail/cloned.latte:1 variable.undefined Undefined variable: $unset',
				'mail/first.latte:1 property.nonObject Cannot access property $x on int.',
				'mail/first.latte:1 variable.undefined Undefined variable: $unset',
				'mail/second.latte:1 property.nonObject Cannot access property $x on int.',
				'mail/second.latte:1 variable.undefined Undefined variable: $unset',
			],
			$this->analyse(),
		);
	}

	public function testAVariablePassedToACallNotLocatedIsPossiblyDefinedWhereNoKnownRenderAssignsIt(): void
	{
		$this->project->write('src/Sender.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Sender
{

	private Vendorlike\Mail\Postman $mails;

	public function __construct(Vendorlike\Mail\Postman $mails)
	{
		$this->mails = $mails;
	}

	public function raw(): string
	{
		return $this->mails->createRaw('unlinked', ['count' => 1]);
	}

}

PHP);
		$this->project->write('src/mail/unlinked.latte', "{\$count}{\$other}\n");

		$opaque = 'Sender.php:3 orisai.nette.latte.fileDiscoveryOpaque Template file discovery is opaque.'
			. ' | template locator ' . MailTemplateLocator::class . ' for Vendorlike\Mail\Postman::createRaw() could not'
			. ' locate the template of the call.';
		$open = ' might not be defined. | Sender calls Vendorlike\Mail\Postman::createRaw(), whose template is not known,'
			. ' which may be this one, so its variables are not known completely.';
		self::assertSame(
			[
				$opaque,
				'mail/unlinked.latte:1 variable.undefined Variable $count' . $open,
				'mail/unlinked.latte:1 variable.undefined Variable $other' . $open,
			],
			$this->analyse(),
		);

		$this->project->write('src/Known.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Known
{

	private Vendorlike\Mail\Postman $mails;

	public function __construct(Vendorlike\Mail\Postman $mails)
	{
		$this->mails = $mails;
	}

	public function send(): string
	{
		return $this->mails->createMessage('known', ['own' => 1]);
	}

}

PHP);
		$this->project->write('src/mail/known.latte', "{\$own}{\$count}{\$other}\n");

		self::assertSame(
			[
				$opaque,
				'mail/known.latte:1 variable.undefined Undefined variable: $other',
				'mail/known.latte:1 variable.undefined Variable $count might not be defined. | It is assigned when Sender'
					. ' calls Vendorlike\Mail\Postman::createRaw(), whose template is not known.',
				'mail/unlinked.latte:1 orisai.nette.latte.orphanTemplate No analysable render, include or layout path'
					. ' reaches this template file.',
			],
			$this->analyse(),
		);
	}

	public function testConstantStringsWhoseAnswersDifferOrAreTooManyAreAskedAsUnknown(): void
	{
		$many = "'n0'";
		for ($i = 1; $i <= 16; $i++) {
			$many = "\$i === $i ? 'n$i' : ($many)";
		}

		$this->project->write('src/other/Chooser.php', <<<PHP
<?php declare(strict_types = 1);

final class Chooser
{

	private Vendorlike\Mail\Postman \$mails;

	public function __construct(Vendorlike\Mail\Postman \$mails)
	{
		\$this->mails = \$mails;
	}

	public function differing(bool \$first): string
	{
		return \$this->mails->createMessage(\$first ? 'engine-first' : 'second', ['count' => 1]);
	}

	public function many(int \$i): string
	{
		return \$this->mails->createMessage($many, ['count' => 1]);
	}

	public function opaque(bool \$first): string
	{
		return \$this->mails->createMessage(\$first ? 'opaque' : 'second', ['count' => 1]);
	}

	public function throwing(bool \$first): string
	{
		return \$this->mails->createMessage(\$first ? 'throwing' : 'second', ['count' => 1]);
	}

}

PHP);
		$this->project->write('src/other/mail/second.latte', "{\$unset}\n");
		$this->project->write('src/partial/Partial.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Partial
{

	private Vendorlike\Mail\Postman $mails;

	public function __construct(Vendorlike\Mail\Postman $mails)
	{
		$this->mails = $mails;
	}

	public function half(bool $first, string $name): string
	{
		return $this->mails->createMessage($first ? 'second' : $name, ['count' => 1]);
	}

}

PHP);
		$this->project->write('src/partial/mail/second.latte', "{\$unset}\n");

		self::assertSame(
			[
				'other/Chooser.php:3 orisai.nette.latte.fileDiscoveryOpaque Template file discovery is opaque. | template locator '
					. MailTemplateLocator::class . ' for Vendorlike\\Mail\\Postman::createMessage() could not locate the template of the call.',
				'other/Chooser.php:3 orisai.nette.latte.fileDiscoveryOpaque Template file discovery is opaque. | template locator '
					. MailTemplateLocator::class . ' for Vendorlike\\Mail\\Postman::createMessage() could not locate the template of the call: The locator fails.',
				'other/mail/second.latte:1 variable.undefined Variable $unset might not be defined. | Only Chooser::differing(), naming no file of its own, reaches this template, so its other renderers are not known.',
				'partial/mail/second.latte:1 variable.undefined Variable $unset might not be defined. | Only Partial::half(), naming no file of its own, reaches this template, so its other renderers are not known.',
			],
			$this->analyse(),
		);
	}

	public function testALocatorTypesTheVariablesItAddsAndReadsTheParametersOfLaterCalls(): void
	{
		$this->project->write('src/GridSetup.php', <<<'PHP'
<?php declare(strict_types = 1);

final class GridSetup
{

	private const CHAINED = 'chained';

	public function setUp(Vendorlike\Grid\DataGrid $grid): void
	{
		$grid->setTemplateFile(__DIR__ . '/grid/main.latte');
		$grid->setItemsDetail(__DIR__ . '/grid/' . self::CHAINED . '.latte')->setTemplateParameters(['outer' => 1]);
		$unknown = $grid->setItemsDetail("{$this->dir()}/unknown.latte");
		$detail = $grid->setItemsDetail(__DIR__ . "/grid/held.latte");
		$detail->setTemplateParameters(['outer' => 1]);
		if (random_int(0, 1) === 1) {
			$detail->setTemplateParameters(['maybe' => 1]);
		}

		$grid->setItemsDetail(random_int(0, 1) === 1 ? __DIR__ . '/grid/typed.latte' : __DIR__ . '/grid/held.latte');
		$grid->setItemsDetail(random_int(0, 1) === 1 ? __DIR__ . '/grid/bare.latte' : __DIR__ . '/grid/held.latte');
	}

	/**
	 * @param array<string, mixed> $parameters
	 */
	public function opened(Vendorlike\Grid\DataGrid $grid, array $parameters): void
	{
		$grid->setItemsDetail(__DIR__ . '/grid/opened.latte')->setTemplateParameters($parameters);
	}

	public function escaping(Vendorlike\Grid\DataGrid $grid): Vendorlike\Grid\ItemDetail
	{
		$detail = $grid->setItemsDetail(__DIR__ . '/grid/escaping.latte');

		return $detail;
	}

	private function dir(): string
	{
		return __DIR__;
	}

}

PHP);
		$this->project->write('src/grid/main.latte', "{\$grid->x}{\$unset}\n");
		$this->project->write('src/grid/chained.latte', "{\$outer->x}{\$item}{\$unset}\n");
		$this->project->write('src/grid/held.latte', "{\$outer->x}{\$maybe}{\$item}{\$unset}\n");
		$this->project->write('src/grid/escaping.latte', "{\$item}{\$unset}\n");
		$this->project->write('src/grid/opened.latte', "{\$unset}\n");

		self::assertSame(
			[
				'GridSetup.php:3 orisai.nette.latte.fileDiscoveryOpaque Template file discovery is opaque. | template locator '
					. GridTemplateLocator::class . ' for Vendorlike\\Grid\\DataGrid::setItemsDetail() could not locate the template of the call.',
				'GridSetup.php:3 orisai.nette.latte.fileDiscoveryOpaque Template file discovery is opaque. | template locator '
					. GridTemplateLocator::class . ' for Vendorlike\\Grid\\DataGrid::setItemsDetail() could not locate the template of the call.',
				'GridSetup.php:3 orisai.nette.latte.fileDiscoveryOpaque Template file discovery is opaque. | template locator '
					. GridTemplateLocator::class . ' for Vendorlike\\Grid\\DataGrid::setItemsDetail() could not locate the template of the call.',
				'grid/chained.latte:1 property.nonObject Cannot access property $x on int.',
				'grid/chained.latte:1 variable.undefined Undefined variable: $unset',
				'grid/escaping.latte:1 variable.undefined Variable $unset might not be defined. | Its renderer GridSetup passes template variables in an array it does not spell out in GridSetup::escaping(), so the variables of this template are not known completely.',
				'grid/held.latte:1 property.nonObject Cannot access property $x on int.',
				'grid/held.latte:1 variable.undefined Undefined variable: $unset',
				'grid/held.latte:1 variable.undefined Variable $maybe might not be defined. | GridSetup::setUp() assigns it only conditionally.',
				'grid/main.latte:1 property.notFound Access to an undefined property Vendorlike\\Grid\\DataGrid::$x.',
				'grid/main.latte:1 variable.undefined Undefined variable: $unset',
				'grid/opened.latte:1 variable.undefined Variable $unset might not be defined. | Its renderer GridSetup passes template variables in an array it does not spell out in GridSetup::opened(), so the variables of this template are not known completely.',
			],
			$this->analyse(),
		);
	}

	public function testAVariableTheLocatorAddsIsDefinedWhateverTheCallsOwnParameters(): void
	{
		$this->project->write('src/added/Mailing.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Mailing
{

	private Vendorlike\Mail\Postman $mails;

	public function __construct(Vendorlike\Mail\Postman $mails)
	{
		$this->mails = $mails;
	}

	/**
	 * @param array<string, mixed> $params
	 */
	public function open(array $params): string
	{
		return $this->mails->createMessage('open', $params);
	}

	public function spelled(): string
	{
		return $this->mails->createMessage('spelled', ['count' => 1]);
	}

}

PHP);
		$this->project->write('src/added/mail/open.latte', "{\$brand->x}{\$unset}\n");
		$this->project->write('src/added/mail/spelled.latte', "{\$brand->x}{\$count}{\$unset}\n");

		self::assertSame(
			[
				'added/mail/open.latte:1 property.nonObject Cannot access property $x on string.',
				'added/mail/open.latte:1 variable.undefined Variable $unset might not be defined. | Its renderer Mailing passes template variables in an array it does not spell out in Mailing::open(), so the variables of this template are not known completely.',
				'added/mail/spelled.latte:1 property.nonObject Cannot access property $x on string.',
				'added/mail/spelled.latte:1 variable.undefined Undefined variable: $unset',
			],
			$this->analyse(),
		);
	}

	public function testAddedVariablesGivenAsNamesAreReportedAtTheCall(): void
	{
		$this->project->write('src/names/Naming.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Naming
{

	private Vendorlike\Mail\Postman $mails;

	public function __construct(Vendorlike\Mail\Postman $mails)
	{
		$this->mails = $mails;
	}

	public function names(): string
	{
		return $this->mails->createMessage('names', ['count' => 1]);
	}

}

PHP);
		self::assertSame(
			[
				'names/Naming.php:3 orisai.nette.latte.fileDiscoveryOpaque Template file discovery is opaque. | template locator '
					. MailTemplateLocator::class . ' for Vendorlike\\Mail\\Postman::createMessage() could not locate the template of the call: Added variables are array<string, PHPStan\\Type\\Type>, variable name to type; key 0 holds string.',
			],
			$this->analyse(),
		);
	}

	public function testAScriptIncludingAFileBeforeItsReceiverIsAssignedRendersWithTheCallsParameters(): void
	{
		$this->project->write('src/Services.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Services
{

	public static function getMailer(): Vendorlike\Mail\Postman
	{
		return new Vendorlike\Mail\Postman();
	}

}

final class Recipient
{

}

PHP);
		foreach (['delete' => "require __DIR__ . '/init.php';\n", 'create' => ''] as $action => $include) {
			$this->project->write("src/scripts/$action.php", <<<PHP
<?php declare(strict_types = 1);

{$include}\$mailer = Services::getMailer();
\$user = new Recipient();
\$agreements = [1, 2];
if (random_int(0, 1) === 1) {
	\$message = \$mailer->createMessage('user-$action', ['recipient' => \$user, 'agreements' => \$agreements]);
}

PHP);
			$this->project->write("src/scripts/mail/user-$action.latte", "{\$recipient->x}\n{\$agreements->x}\n");
		}

		$this->project->write('src/scripts/init.php', <<<'PHP'
<?php declare(strict_types = 1);

$initialized = true;

PHP);

		self::assertSame(
			[
				'scripts/mail/user-create.latte:1 property.notFound Access to an undefined property Recipient::$x.',
				'scripts/mail/user-create.latte:2 property.nonObject Cannot access property $x on array<int, int>.',
				'scripts/mail/user-delete.latte:1 property.notFound Access to an undefined property Recipient::$x.',
				'scripts/mail/user-delete.latte:2 property.nonObject Cannot access property $x on array<int, int>.',
			],
			$this->analyse(),
		);
	}

	public function testAFactoryVariableOneWaysTemplateClassLacksIsPossiblyUndefined(): void
	{
		$this->project->write('src/PlainControl.php', <<<'PHP'
<?php declare(strict_types = 1);

final class PlainControl extends Nette\Application\UI\Control
{

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/shared.latte');
		$template->render();
	}

}

PHP);
		$this->project->write('src/OwnTemplate.php', <<<'PHP'
<?php declare(strict_types = 1);

final class OwnTemplate extends Nette\Bridges\ApplicationLatte\Template
{

}

PHP);
		$this->project->write('src/OwnControl.php', <<<'PHP'
<?php declare(strict_types = 1);

final class OwnControl extends Nette\Application\UI\Control
{

	public function formatTemplateClass(): string
	{
		return OwnTemplate::class;
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/shared.latte');
		$template->render();
	}

}

PHP);
		$this->project->write('src/shared.latte', "{\$baseUrl}\n");

		self::assertSame(
			[
				'shared.latte:1 variable.undefined Variable $baseUrl might not be defined. | The template class OwnTemplate of OwnControl does not declare it.',
			],
			$this->analyse(),
		);
	}

	/**
	 * @return list<string>
	 */
	private function analyse(): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => ['php', 'latte'],
				'scanDirectories' => [$this->project->path('vendorlike')],
				'orisai' => [
					'nette' => [
						'latte' => [
							'enabled' => true,
							'discovery' => [
								'enabled' => true,
								'storePath' => $this->project->path('discovery'),
							],
							'templateFactoryContainerLoader' => __DIR__ . '/../Locator/default-template-container-loader.php',
						],
					],
				],
			],
			['src'],
			[
				'mailLocator' => [
					'class' => MailTemplateLocator::class,
					'tags' => ['orisai.nette.latte.templateLocator'],
				],
				'gridLocator' => [
					'class' => GridTemplateLocator::class,
					'tags' => ['orisai.nette.latte.templateLocator'],
				],
			],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			if (in_array($message['identifier'], self::UNRELATED_IDENTIFIERS, true)) {
				continue;
			}

			$findings[] = str_replace($this->project->path('src') . '/', '', $message['file']) . ':' . $message['line']
				. ' ' . $message['identifier'] . ' ' . $message['message'];
		}

		sort($findings);

		return $findings;
	}

}
