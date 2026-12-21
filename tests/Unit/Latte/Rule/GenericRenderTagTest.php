<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Rule;

use OriPhpstan\Nette\Latte\Bridge\Callers\GenericRenders;
use OriPhpstan\Nette\Latte\Rule\GenericRenderAnnotationRule;
use OriPhpstan\Nette\Latte\Rule\LatteMethodTags;
use OriPhpstan\Nette\Support\Tag\TagFiles;
use OriPhpstan\Nette\Support\Tag\TagOverrideRule;
use PHPStan\Parser\Parser;
use PHPStan\PhpDoc\StubFilesProvider;
use PHPStan\PhpDocParser\Lexer\Lexer;
use PHPStan\PhpDocParser\Parser\PhpDocParser;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function assert;

/**
 * An override inherits the tag of the method it overrides: reported where it does not fit the override, and an own
 * tag must keep rendering what the overridden method renders as its callers pass it.
 *
 * @extends RuleTestCase<GenericRenderAnnotationRule|TagOverrideRule>
 */
final class GenericRenderTagTest extends RuleTestCase
{

	use VersionGroupGate;

	private const NS = 'Tests\OriPhpstan\Nette\Unit\Latte\Rule\Fixtures\GenericRender\\';

	private const FILES = [__DIR__ . '/Fixtures/GenericRender/Renders.php', __DIR__ . '/Fixtures/GenericRender/Renderer.php'];

	private bool $override = false;

	/** @return list<string> */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/phpstan-test.neon'];
	}

	/** @return GenericRenderAnnotationRule|TagOverrideRule */
	protected function getRule(): Rule
	{
		$stubParser = self::getContainer()->getService('stubParser');
		assert($stubParser instanceof Parser);
		$files = new TagFiles(self::getContainer()->getByType(StubFilesProvider::class), $stubParser);
		$renders = new GenericRenders(
			self::getContainer()->getByType(Lexer::class),
			self::getContainer()->getByType(PhpDocParser::class),
			$files,
		);

		return $this->override
			? new TagOverrideRule([new LatteMethodTags(true, $renders)], $files)
			: new GenericRenderAnnotationRule($renders);
	}

	public function testAnInheritedTagIsReportedWhereItDoesNotFitTheOverride(): void
	{
		$this->analyse(self::FILES, [
			[
				'@orisai-nette-latte-generic-render of ' . self::NS . 'Renderer::relay() (inherited from ' . self::NS
					. 'Renders::relay()) names $template, which it neither renders nor passes on.',
				21,
			],
		]);
	}

	public function testAnOwnTagKeepsRenderingWhatTheOverriddenMethodRenders(): void
	{
		$this->override = true;
		$this->analyse(self::FILES, [
			[
				'@orisai-nette-latte-generic-render $other of ' . self::NS . 'Renderer::show() is incompatible with'
					. ' @orisai-nette-latte-generic-render $template of ' . self::NS . 'Renders::show(): it must also render'
					. ' parameter #1 $template as its callers pass it.',
				15,
				'A caller holding the overridden method\'s class relies on its tag: an override may widen the parameters'
					. ' whose template it renders as its callers pass it.',
			],
		]);
	}

}
