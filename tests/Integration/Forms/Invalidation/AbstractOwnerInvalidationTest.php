<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;

// The traced form of an abstract owner joins its concrete subclasses: a subclass appearing in a file of its own, which
// no file the answer read names, moves the abstract class's reader, and a warm run equals a cold one.
final class AbstractOwnerInvalidationTest extends FormsInvalidationMatrixCase
{

	public function testANewSubclassMovesTheAbstractOwnersForm(): void
	{
		$this->assertScenario(
			'abstract-subclasses',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'AbstractOwnerSecond.php',
						self::subclassSource('AbstractOwnerSecond', 'second'),
					),
					'expect' => [$this->ownerDump('first: string|null, second: string|null')],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->delete(
						'AbstractOwnerFirst.php',
					),
					'expect' => [$this->ownerDump('second: string|null')],
				],
			],
			null,
			[$this->ownerDump('first: string|null')],
		);
	}

	protected function seed(InvalidationScenario $scenario): void
	{
		$scenario->write('AbstractOwner.php', self::ownerSource());
		$scenario->write('AbstractOwnerFirst.php', self::subclassSource('AbstractOwnerFirst', 'first'));
	}

	private function ownerDump(string $fields): string
	{
		return $this->rawDump(
			21,
			'Nette\Utils\ArrayHash{base: string, ' . $fields . ', ...<mixed>}',
			'AbstractOwner.php',
		);
	}

	private static function ownerSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use function OriPhpstan\Nette\Forms\Testing\dumpFormValues;

abstract class AbstractOwner extends \Nette\Application\UI\Control
{

	protected function createComponentForm(): \Nette\Application\UI\Form
	{
		$form = new \Nette\Application\UI\Form();
		$form->addText('base');
		$this->fill($form);

		return $form;
	}

	abstract protected function fill(\Nette\Application\UI\Form $form): void;

	public function probe(): void
	{
		dumpFormValues($this['form']);
	}

}

PHP;
	}

	private static function subclassSource(string $class, string $field): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class $class extends AbstractOwner
{

	protected function fill(\\Nette\\Application\\UI\\Form \$form): void
	{
		\$form->addText('$field');
	}

}

PHP;
	}

}
