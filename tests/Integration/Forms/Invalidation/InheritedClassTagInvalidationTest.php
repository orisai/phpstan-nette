<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;

/**
 * A class tag of a parent class or an interface, changed in its own file, re-analyses the subclass checked against it
 * and the files reading the subclass.
 */
final class InheritedClassTagInvalidationTest extends FormsInvalidationMatrixCase
{

	private const Conflict = 'TagChild.php:3 :: orisai.nette.forms.conflictingInheritedTags :: TagChild inherits'
		. ' @orisai-nette-form-read-type int from TagBase and @orisai-nette-form-read-type string from TagReads; declare'
		. ' one compatible with both.';

	private const Outside = 'TagWritesFloat.php:7 :: orisai.nette.forms.incompatibleTagOverride ::'
		. ' @orisai-nette-form-write-type float on TagWritesFloat is incompatible with @orisai-nette-form-write-type'
		. ' string of int|string on TagWrites: it accepts float, outside the bound int|string.';

	public function testAClassTagOfAnAncestorInAnotherFile(): void
	{
		$this->assertScenario(
			'inherited-class-tag',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'TagReads.php',
						self::interface('string'),
					),
					'expect' => [$this->valuesDump(19, 'name: string', 'TagConsumer.php')],
					'reanalysed' => ['TagChild.php', 'TagConsumer.php', 'TagReads.php'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'TagBase.php',
						self::base('/** @orisai-nette-form-read-type int */'),
					),
					'expect' => [self::Conflict, $this->valuesDump(19, 'name: mixed', 'TagConsumer.php')],
					'reanalysed' => ['TagBase.php', 'TagChild.php', 'TagConsumer.php'],
				],
			],
			null,
			[$this->valuesDump(19, 'name: int', 'TagConsumer.php')],
		);
	}

	public function testTheBoundOfAWriteTypeTwoClassesUpEdited(): void
	{
		$write = static fn (string $class, string $parent, string $type): callable => static fn (
			InvalidationScenario $scenario
		) => $scenario->write($class . '.php', self::writes($class, $parent, $type));
		$this->assertScenario(
			'write-type-bound',
			[
				[
					'mutate' => $write('TagWrites', '\Nette\Forms\Controls\BaseControl', 'string of int|string'),
					'expect' => [self::Outside, $this->valuesDump(19, 'name: int', 'TagConsumer.php')],
					'reanalysed' => ['TagUntagged.php', 'TagWrites.php', 'TagWritesFloat.php'],
				],
			],
			static function (InvalidationScenario $scenario) use ($write): void {
				$write('TagWrites', '\Nette\Forms\Controls\BaseControl', 'string of float|int|string')($scenario);
				$scenario->write(
					'TagUntagged.php',
					"<?php declare(strict_types = 1);\n\nclass TagUntagged extends TagWrites\n{\n\n}\n",
				);
				$write('TagWritesFloat', 'TagUntagged', 'float')($scenario);
			},
			[$this->valuesDump(19, 'name: int', 'TagConsumer.php')],
		);
	}

	protected function seed(InvalidationScenario $scenario): void
	{
		$scenario->write('TagReads.php', self::interface('int'));
		$scenario->write('TagBase.php', self::base(''));
		$scenario->write('TagChild.php', <<<'PHP'
<?php declare(strict_types = 1);

final class TagChild extends TagBase implements TagReads
{

}

PHP);
		$scenario->write('TagConsumer.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Form;
use function OriPhpstan\Nette\Forms\Testing\dumpFormValues;

final class TagConsumer extends \Nette\Application\UI\Control
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addComponent(new TagChild(), 'name');

		return $form;
	}

	public function probe(): void
	{
		dumpFormValues($this['form']);
	}

}

PHP);
	}

	private static function writes(string $class, string $parent, string $type): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

/**
 * @orisai-nette-form-read-type mixed
 * @orisai-nette-form-write-type {$type}
 */
class {$class} extends {$parent}
{

}

PHP;
	}

	private static function interface(string $type): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

/** @orisai-nette-form-read-type {$type} */
interface TagReads
{

}

PHP;
	}

	private static function base(string $doc): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

{$doc}
class TagBase extends Nette\\Forms\\Controls\\BaseControl
{

}

PHP;
	}

}
