<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\TemplateProperties;

use OriPhpstan\Nette\Latte\Bridge\TemplateProperties\FileUses;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_column;

final class FileUsesTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/**
	 * @requires PHP >= 8.0
	 */
	public function testANamespacedFileNamesTheClassesOfItsTypesTagsAndChecks(): void
	{
		$uses = $this->uses(<<<'PHP'
<?php declare(strict_types = 1);

namespace App;

use App\Templates\FooTemplate;

final class Holder
{

	/** @var \App\Documented */
	public $documented;

	private \App\Left|\App\Right $either;

	public function __construct(private \App\Promoted $promoted)
	{
	}

	public function check(object $presenter): void
	{
		if ($presenter instanceof FooTemplate) {
			$presenter->changeAction('detail');
		}
	}

}

function helper(): void
{
	new \App\Made();
}

PHP);

		self::assertTrue($uses->namesInType('App\Documented'));
		self::assertTrue($uses->namesInType('App\Left'));
		self::assertTrue($uses->namesInType('App\Right'));
		self::assertTrue($uses->namesInType('App\Promoted'));
		self::assertTrue($uses->names('App\Templates\FooTemplate'));
		self::assertFalse($uses->names('App\Unnamed'));
		self::assertTrue($uses->changesAction());
		self::assertContains('app\made', array_column($uses->creations(), 'class'));
	}

	private function uses(string $code): FileUses
	{
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		self::assertInstanceOf(Parser::class, $parser);

		return FileUses::of($parser->parseString($code));
	}

}
