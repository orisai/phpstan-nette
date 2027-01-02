<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte;

use OriPhpstan\Nette\Latte\Version\ShapeFamily;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function basename;
use function dirname;
use function in_array;
use function strpos;

/** The runtime internals generated code calls are ignored without an unmatched-ignore error on either Latte line. */
final class RuntimeInternalsIgnoreSpawnTest extends BaseTestCase
{

	private const RUNTIME_INTERNAL_IDENTIFIERS = [
		'ignore.unmatched',
		'shipmonk.deadConstant',
		'shipmonk.deadMethod',
		'property.private',
		'property.notFound',
		'method.internal',
		'property.internal',
		'staticMethod.internalClass',
	];

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('runtime-internals-ignore');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testNoRuntimeInternalAndNoUnmatchedIgnoreOnTheInstalledLine(): void
	{
		self::assertSame([], $this->runtimeInternalFindings([]));
	}

	/**
	 * Without the ignore entries the corpus reports none of the internals either, the entries every line shares left
	 * out.
	 */
	public function testTheInstalledLinesInternalsAreNotReportedWithoutTheIgnoreEntries(): void
	{
		$findings = [];
		foreach ($this->runtimeInternalFindings(['ignoreErrors!' => []]) as $finding) {
			if (
				strpos($finding, 'shipmonk.deadMethod') === false
				&& strpos($finding, 'LATTE_EDGE_FINGERPRINT') === false
			) {
				$findings[] = $finding;
			}
		}

		self::assertSame([], $findings);
	}

	/**
	 * @param array<string, mixed> $parameters
	 * @return list<string>
	 */
	private function runtimeInternalFindings(array $parameters): array
	{
		$this->project->write(
			'src/page.latte',
			"{varType string \$x}\n{block content}{\$x}{/block}\n{snippet s}{\$x}{/snippet}\n{include #content}\n",
		);
		$this->project->write('src/xml.latte', "{contentType application/xml}\n{varType string \$x}\n<a>{\$x}</a>\n");
		$this->project->write('src/layout.latte', "{layout none}\n{varType string \$x}\n{\$x}\n");
		$this->project->write(
			'src/computed.latte',
			"{varType string \$x}\n{extends \$x === 'a' ? 'page.latte' : 'layout.latte'}\n{block content}child{/block}\n",
		);
		if (TestAdapter::factory()->family()->latteLine === ShapeFamily::LATTE_31) {
			$this->project->write(
				'src/child.latte',
				"{extends 'page.latte', x => 'a'}\n{block content}child{/block}\n",
			);
		}

		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + $parameters + [
				'fileExtensions' => ['php', 'latte'],
				'reportUnmatchedIgnoredErrors' => true,
				'orisai' => ['nette' => ['latte' => ['enabled' => true]]],
			],
			['src'],
			[],
			[],
			// Reports the access to an internal property.
			[
				dirname(__DIR__, 3) . '/' . VendorDirectory::name() . '/phpstan/phpstan/conf/bleedingEdge.neon',
				$this->project->extensionConfig(),
			],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			if (in_array($message['identifier'], self::RUNTIME_INTERNAL_IDENTIFIERS, true)) {
				$findings[] = basename($message['file']) . ':' . $message['line'] . ' ' . $message['identifier'] . ' '
					. $message['message'];
			}
		}

		return $findings;
	}

}
