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

	public function testAWriteOnATemplateNamesTheClassesOfTheObjectOwningIt(): void
	{
		$uses = $this->uses(<<<'PHP'
<?php declare(strict_types = 1);

namespace App;

final class Host
{

	private Child $child;

	public function setUp(Child $given, object $any): void
	{
		$this->template->own = 1;
		$given->template->given = 1;
		$this->child->getTemplate()->held = 1;
		(new Child())->template->created = 1;
		$given->createTemplate()->fresh = 1;
		$any->template->any = 1;
		$template = $given->template;
		$template->local = 1;
		$own = $this->template;
		$own->viaOwn = 1;
		$created = $this->createTemplate();
		$created->viaCreated = 1;
		$this['child']->template->viaComponent = 1;
		$this->getComponent('child')->template->viaGetComponent = 1;
		$this['other']->template->viaUndeclared = 1;
		Registry::template()->viaStatic = 1;
		$handler = function () use ($template, $any): void {
			$template->inClosure = 1;
			$inner = $any->template;
			$inner->viaAny = 1;
		};
	}

	protected function createComponentChild(): Child
	{
		return new Child();
	}

	public function createTemplate(): object
	{
		$template = parent::createTemplate();
		$template->viaParent = 1;

		return $template;
	}

	public function fill(object $template): void
	{
		$template->viaParameter = 1;
	}

}

PHP);

		$owners = [];
		foreach ($uses->uses() as $use) {
			if ($use['kind'] === 'write' && $use['classes'] === [FileUses::TEMPLATE]) {
				$owners[(string) $use['member']] = $use['owners'];
			}
		}

		self::assertSame(
			[
				'own' => [],
				'given' => ['app\\child'],
				'held' => ['app\\child'],
				'created' => ['app\\child'],
				'fresh' => [],
				'any' => [FileUses::UNKNOWN],
				'local' => ['app\\child'],
				'viaOwn' => [],
				'viaCreated' => [],
				'viaComponent' => ['app\\child'],
				'viaGetComponent' => ['app\\child'],
				'viaUndeclared' => [FileUses::UNKNOWN],
				'viaStatic' => [FileUses::UNKNOWN],
				'inClosure' => ['app\\child'],
				'viaAny' => [FileUses::UNKNOWN],
				'viaParent' => [],
			],
			$owners,
		);
	}

	private function uses(string $code): FileUses
	{
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		self::assertInstanceOf(Parser::class, $parser);

		return FileUses::of($parser->parseString($code));
	}

}
