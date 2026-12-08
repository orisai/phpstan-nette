<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;

// The traced form of an abstract owner of a closed project joins its concrete subclasses: a subclass appearing in a file
// of its own, which no file the answer read names, moves the abstract class's reader, and a warm run equals a cold one.
// An open project reads what the owner itself adds (design-rulings.md 2026-12-08): the subclasses move nothing.
final class AbstractOwnerInvalidationTest extends FormsInvalidationMatrixCase
{

	public function testAnOpenProjectReadsTheAbstractOwnersOwnFields(): void
	{
		$own = [$this->ownerDump()];
		$this->assertScenario(
			'abstract-subclasses-open',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'AbstractOwnerSecond.php',
						self::subclassSource('AbstractOwnerSecond', 'second'),
					),
					'expect' => $own,
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->delete(
						'AbstractOwnerFirst.php',
					),
					'expect' => $own,
				],
			],
			null,
			$own,
		);
	}

	// Every object of the abstract class is one of its concrete subclasses: their join, nothing left open.
	public function testANewSubclassMovesTheAbstractOwnersForm(): void
	{
		$this->setParameter('projectType', 'closed');
		// The library's own tests (an eval among them) would leave the class hierarchy index incomplete.
		$this->setParameter('orisai.trace.testPaths', []);
		$this->assertScenario(
			'abstract-subclasses',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'AbstractOwnerSecond.php',
						self::subclassSource('AbstractOwnerSecond', 'second'),
					),
					'expect' => [$this->closedDump('base: string, first: string|null, second: string|null')],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->delete(
						'AbstractOwnerFirst.php',
					),
					'expect' => [$this->closedDump('base: string, second: string')],
				],
			],
			null,
			[$this->closedDump('base: string, first: string')],
		);
	}

	private function closedDump(string $fields): string
	{
		return $this->rawDump(21, 'Nette\Utils\ArrayHash{' . $fields . '}', 'AbstractOwner.php');
	}

	protected function seed(InvalidationScenario $scenario): void
	{
		$scenario->write('AbstractOwner.php', self::ownerSource());
		$scenario->write('AbstractOwnerFirst.php', self::subclassSource('AbstractOwnerFirst', 'first'));
	}

	private function ownerDump(): string
	{
		return $this->rawDump(21, 'Nette\Utils\ArrayHash{base: string, ...<mixed>}', 'AbstractOwner.php');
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
