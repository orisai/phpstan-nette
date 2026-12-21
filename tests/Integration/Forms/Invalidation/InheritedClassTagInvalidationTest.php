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
