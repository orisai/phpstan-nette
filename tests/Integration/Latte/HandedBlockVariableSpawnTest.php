<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function sort;
use function strpos;
use const PHP_VERSION_ID;

/** A variable a template assigns before a block or an {embed} is defined in its blocks and read by them. */
final class HandedBlockVariableSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('handed-block-variable');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testABlockReadsWhatItIsHanded(): void
	{
		$this->project->write('src/layout.latte', "{block head}{/block}{include content}\n");
		$this->project->write('src/card.latte', "{block head}{/block}\n");
		$this->project->write('src/page.latte', <<<'LATTE'
{varType bool $flag}
{layout 'layout.latte'}
{block content}
{if $flag}
{var $title = 'a'}
{embed 'card.latte'}{block head}{$title}{/block}{/embed}
{/if}
{if $flag}{var $possible = 'a'}{/if}
{block inner}
{$possible}
{/block}
{var $unread = 1}
{foreach ['a', 'b'] as $name}
{var $cell = $name . 'c'}
{block $name}{$cell}{/block}
{/foreach}
{foreach ['a', 'b'] as $other}
{block "{$other}x"}{$later}{/block}
{foreach ['c'] as $later}{$later}{/foreach}
{/foreach}
{var $own = 'b'}{$own}
{foreach ['c'] as $own}{$own}{/foreach}
{include own}
{/block}
{define own}
{foreach ['d'] as $own}{$own}{/foreach}
{/define}

LATTE);

		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'phpVersion' => PHP_VERSION_ID,
				'fileExtensions' => ['php', 'latte'],
				'featureToggles' => ['unusedVariable' => true],
				'strictRules' => ['allRules' => true],
				'orisai' => ['nette' => ['latte' => ['enabled' => true]]],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			$identifier = (string) $message['identifier'];
			if (strpos($identifier, 'nette') === false) {
				$findings[] = basename($message['file']) . ':' . $message['line'] . ' ' . $identifier . ' '
					. $message['message'];
			}
		}

		sort($findings);
		self::assertSame([
			'page.latte:10 variable.undefined Variable $possible might not be defined. | The template assigns it on some ways to the block only.',
			'page.latte:12 variable.unused Variable $unread is never read.',
			'page.latte:18 variable.undefined Variable $later might not be defined. | The template assigns it on some ways to the block only.',
		], $findings);
	}

}
