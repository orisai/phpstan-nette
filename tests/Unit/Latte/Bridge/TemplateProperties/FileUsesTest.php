<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\TemplateProperties;

use OriPhpstan\Nette\Latte\Bridge\TemplateProperties\FileUses;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_column;
use function implode;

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
		$held = $this['child'];
		$held->template->viaHeld = 1;
		$sibling = $this->getSibling();
		$sibling->template->viaHeldMethod = 1;
		$either = $this['child'];
		$either = make();
		$either->template->viaEither = 1;
		$own = $this->template;
		$own->viaOwn = 1;
		$created = $this->createTemplate();
		$created->viaCreated = 1;
		$this['child']->template->viaComponent = 1;
		$this->getComponent('child')->template->viaGetComponent = 1;
		$this['other']->template->viaUndeclared = 1;
		$this->getSibling()->template->viaMethod = 1;
		$this->presenter->template->viaProperty = 1;
		$this->getChild()->template->viaDeclaredMethod = 1;
		$given->template->listed['key'][] = 1;
		$given->template->add('added', 1)->setParameters(['first' => 1, 'second' => 2, 3]);
		$given->template->setParameters($any);
		Registry::template()->viaStatic = 1;
		$handler = function () use ($template, $any, $held): void {
			$held->template->heldInClosure = 1;
			$template->inClosure = 1;
			$inner = $any->template;
			$inner->viaAny = 1;
		};
	}

	protected function createComponentChild(): Child
	{
		return new Child();
	}

	private function getChild(): Child
	{
		return $this->child;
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
		foreach ($uses->templateWrites() as $write) {
			$owners[implode(', ', $write['names'])] = $write['owners'];
		}

		self::assertSame(
			[
				'given' => ['app\\child'],
				'held' => ['app\\child'],
				'created' => ['app\\child'],
				'any' => [FileUses::UNKNOWN],
				'local' => ['app\\child'],
				'viaHeld' => ['app\\child'],
				'viaHeldMethod' => ['App\\Host::getsibling'],
				'viaEither' => ['app\\child', FileUses::UNKNOWN],
				'viaComponent' => ['app\\child'],
				'viaGetComponent' => ['app\\child'],
				'viaUndeclared' => ['App\\Host::createcomponentother'],
				'viaMethod' => ['App\\Host::getsibling'],
				'viaProperty' => ['App\\Host::$presenter'],
				'viaDeclaredMethod' => ['app\\child'],
				'listed' => ['app\\child'],
				'first, second' => ['app\\child'],
				'added' => ['app\\child'],
				FileUses::ANY_NAME => ['app\\child'],
				'viaStatic' => [FileUses::UNKNOWN],
				'heldInClosure' => ['app\\child'],
				'inClosure' => ['app\\child'],
				'viaAny' => [FileUses::UNKNOWN],
			],
			$owners,
		);
	}

	public function testThePrefixedTagsOverrideThePlainOnes(): void
	{
		$uses = $this->uses(<<<'PHP'
<?php declare(strict_types = 1);

namespace App;

final class Host
{

	/**
	 * @phpstan-var Child
	 * @var Control
	 */
	private $child;

	/**
	 * @phan-param Child $given
	 * @param Control $given
	 */
	public function fill($given): void
	{
		$given->template->given = 1;
		$this->child->template->held = 1;
		$this->made()->template->made = 1;
		/**
		 * @phpstan-var Child $local
		 * @var Control $local
		 */
		$local = make();
		$local->template->local = 1;
	}

	/**
	 * @phpstan-return Child
	 * @return Control
	 */
	private function made()
	{
		return $this->child;
	}

}

PHP);

		$owners = [];
		foreach ($uses->templateWrites() as $write) {
			$owners[implode(', ', $write['names'])] = $write['owners'];
		}

		self::assertSame(
			['given' => ['app\\child'], 'held' => ['app\\child'], 'made' => ['app\\child'], 'local' => ['app\\child']],
			$owners,
		);
	}

	public function testAWriteOfANameTheCodeDoesNotSpellIsOfAnyName(): void
	{
		$uses = $this->uses(<<<'PHP'
<?php

$control = make();
$control->template->$name = 1;
$control->template->add($name, 1);
$control->template->setParameters([1, 'a' => 1, $name => 1]);
$control->template->setParameters([...$values]);
$control->template->setParameters([1]);
PHP);

		self::assertSame(
			[[FileUses::ANY_NAME], [FileUses::ANY_NAME], ['a', FileUses::ANY_NAME], [FileUses::ANY_NAME]],
			array_column($uses->templateWrites(), 'names'),
		);
	}

	public function testAWriteOutsideAClassIsOnATemplateOfAnObjectOfNoKnownClass(): void
	{
		$uses = $this->uses("<?php\n\n\$control = make();\n\$control->template->x = 1;\n");

		self::assertSame(
			[['names' => ['x'], 'owners' => [FileUses::UNKNOWN]]],
			$uses->templateWrites(),
		);
	}

	public function testATemplateHandedToACallAndWhatIsWrittenOnAParameterAreKeptByTheNameOfTheCallee(): void
	{
		$uses = $this->uses(<<<'PHP'
<?php declare(strict_types = 1);

namespace App;

final class Host
{

	public function setUp(Child $child, Filler $filler): void
	{
		$filler->Fill($child->template);
		fill_all($child->getTemplate());
		Filler::fillStatic($child->template);
		new Holder($child->template);
		$filler->own($this->template);
		$filler->other(...);
	}

	/**
	 * @param mixed $second
	 */
	public function fill(Template $template, $second): void
	{
		$template->a = 1;
		$second->add('b', 1);
		$local = $second;
		$local->c = 1;
		$this->inner($template);
		(function () use ($template): void {
			$template->d = 1;
		})();
	}

}

PHP);

		self::assertSame(
			[
				['owners' => ['app\\child'], 'callee' => 'fill'],
				['owners' => ['app\\child'], 'callee' => 'fill_all'],
				['owners' => ['app\\child'], 'callee' => 'fillstatic'],
				['owners' => ['app\\child'], 'callee' => '__construct'],
			],
			$uses->templatesHandedOn(),
		);
		self::assertSame(
			[
				['names' => ['a'], 'classes' => ['app\\template']],
				['names' => ['b'], 'classes' => ['app\\mixed']],
				['names' => ['d'], 'classes' => ['app\\template']],
			],
			$uses->parameterWrites('fill'),
		);
		self::assertSame(['inner'], $uses->parametersPassedTo('fill'));
		self::assertSame([], $uses->parameterWrites('setup'));
	}

	private function uses(string $code): FileUses
	{
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		self::assertInstanceOf(Parser::class, $parser);

		$facts = FileUses::of($parser->parseString($code))->toFacts();
		$stored = FileUses::fromFacts($facts);
		self::assertSame($facts, $stored->toFacts());

		return $stored;
	}

}
