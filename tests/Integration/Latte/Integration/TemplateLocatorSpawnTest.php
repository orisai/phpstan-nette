<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Integration\Latte\Locator\MailTemplateLocator;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function in_array;
use function sort;
use function str_replace;

// A template locator an application registers tells the tracer which templates a call of a library renders: the
// located template is rendered with the call's parameters, a located file that does not exist is reported at the
// call, a name the locator cannot read links every template of its pattern as possibly rendered, and a call it
// cannot locate is reported as opaque.
final class TemplateLocatorSpawnTest extends BaseTestCase
{

	private const UNRELATED_IDENTIFIERS = [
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
		$this->project->write('vendorlike/MailManager.php', <<<'PHP'
<?php declare(strict_types = 1);

namespace Vendorlike\Mail;

final class MailManager
{

	public const TEMPLATE_VARIABLES = ['brand'];

	/**
	 * @param array<string, mixed> $params
	 */
	public function createMessage(string $name, array $params): string
	{
		return $name . count($params);
	}

	public function createRaw(string $name): string
	{
		return $name;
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

	private Vendorlike\Mail\MailManager $mails;

	public function __construct(Vendorlike\Mail\MailManager $mails)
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
					. MailTemplateLocator::class . ' for Vendorlike\\Mail\\MailManager::createMessage().',
				'Notifier.php:3 orisai.nette.latte.fileDiscoveryOpaque Template file discovery is opaque. | template locator '
					. MailTemplateLocator::class . ' for Vendorlike\\Mail\\MailManager::createRaw() could not locate the template of the call.',
				'mail/lonely.latte:1 orisai.nette.latte.possiblyUndefinedVariable Variable $lonely might not be defined. | Only Notifier::any(), naming no file of its own, reaches this template, so its other renderers are not known.',
				'mail/reset.latte:1 orisai.nette.latte.possiblyUndefinedVariable Variable $name might not be defined. | It is assigned when Notifier::any() renders this template, but not when Notifier::reset() does.',
				'mail/reset.latte:1 orisai.nette.latte.possiblyUndefinedVariable Variable $token might not be defined. | It is assigned when Notifier::reset() renders this template, but not when Notifier::any() does.',
				'mail/reset.latte:1 property.nonObject Cannot access property $x on int.',
				'mail/welcome.latte:1 property.nonObject Cannot access property $x on string.',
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
				'shared.latte:1 orisai.nette.latte.possiblyUndefinedVariable Variable $baseUrl might not be defined. | The template class OwnTemplate of OwnControl does not declare it.',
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
							'firstPartyPaths' => [$this->project->path('src')],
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
