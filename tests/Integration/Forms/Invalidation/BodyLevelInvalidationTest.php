<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function array_merge;

/**
 * Group C: edits that leave every exported node byte-identical; each file that read a shape depends on the files the
 * shape was read from.
 */
final class BodyLevelInvalidationTest extends FormsInvalidationMatrixCase
{

	public function testFieldAddedToAFormSubclassConstructorBody(): void
	{
		$this->assertScenario('c1-field-added', [
			[
				'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
					'ScratchForm.php',
					$this->formSource("\t\t\$this->addText('ctorField');\n\t\t\$this->addText('addedField');\n"),
				),
				'expect' => $this->dumps(
					'ctorField: string, addedField: string, childField: string, pairField: string',
					'ctorField: string, addedField: string, sharedField: string',
					'ctorField: string, addedField: string, grandField: string',
					'ctorField: string, addedField: string, traitField: string',
					'ctorField: string, addedField: string, factoryField: string',
				),
			],
		]);
	}

	/**
	 * A field removed from a form subclass constructor and put back: step 0 pins the stale negative, step 1 the stale
	 * positive.
	 */
	public function testFieldRemovedFromAFormSubclassConstructorBodyAndPutBack(): void
	{
		$this->assertScenario('c2-field-removed', [
			[
				'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
					'ScratchForm.php',
					$this->formSource(''),
				),
				'expect' => array_merge(
					$this->dumps(
						'childField: string, pairField: string',
						'sharedField: string',
						'grandField: string',
						'traitField: string',
						'factoryField: string',
					),
					[$this->missingComponent('ctorField', true)],
				),
			],
			[
				'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
					'ScratchForm.php',
					$this->formSource(),
				),
				'expect' => $this->seedErrors(),
			],
		]);
	}

	public function testFieldRetypedInAFormSubclassConstructorBody(): void
	{
		$this->assertScenario('c3-field-retyped', [
			[
				'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
					'ScratchForm.php',
					$this->formSource("\t\t\$this->addCheckbox('ctorField');\n"),
				),
				'expect' => $this->dumps(
					'ctorField: bool, childField: string, pairField: string',
					'ctorField: bool, sharedField: string',
					'ctorField: bool, grandField: string',
					'ctorField: bool, traitField: string',
					'ctorField: bool, factoryField: string',
				),
			],
		]);
	}

	/**
	 * An add wrapped in an undecided condition is possibly present: optional in the values, its literal read possibly
	 * missing.
	 */
	public function testStatementWrappedInAConditional(): void
	{
		// The condition reads $_SERVER so PHPStan cannot decide it: a decidable one would fold the branch away or add
		// an alwaysTrue finding.
		$this->assertScenario('c4-conditional', [
			[
				'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
					'ScratchForm.php',
					$this->formSource(
						"\t\tif (isset(\$_SERVER['SCRATCH_FLAG'])) {\n"
						. "\t\t\t\$this->addText('ctorField');\n"
						. "\t\t}\n",
					),
				),
				'expect' => array_merge(
					$this->dumps(
						'ctorField: string|null, childField: string, pairField: string',
						'ctorField: string|null, sharedField: string',
						'ctorField: string|null, grandField: string',
						'ctorField: string|null, traitField: string',
						'ctorField: string|null, factoryField: string',
					),
					[$this->missingComponent('ctorField', false)],
				),
			],
		]);
	}

	public function testBodyEditInAnInheritedFactoryDeclaredInTheParentClass(): void
	{
		$this->assertScenario('c5-parent-body', [
			[
				'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
					'ScratchParentControl.php',
					$this->parentSource("\t\t\$form->addCheckbox('sharedField');\n"),
				),
				'expect' => $this->dumps(
					'ctorField: string, childField: string, pairField: string',
					'ctorField: string, sharedField: bool',
					'ctorField: string, grandField: string',
					'ctorField: string, traitField: string',
					'ctorField: string, factoryField: string',
				),
			],
		]);
	}

	public function testBodyEditInATraitDeclaredFactory(): void
	{
		$this->assertScenario('c6-trait-body', [
			[
				'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
					'ScratchFactoryTrait.php',
					$this->factoryTraitSource("\t\t\$form->addCheckbox('traitField');\n"),
				),
				'expect' => $this->dumps(
					'ctorField: string, childField: string, pairField: string',
					'ctorField: string, sharedField: string',
					'ctorField: string, grandField: string',
					'ctorField: string, traitField: bool',
					'ctorField: string, factoryField: string',
				),
			],
		]);
	}

	/**
	 * The delegate hop: ScratchFormFactory::create(), which the consumer never names, reaches it through
	 * createComponentFactoryMade() two files away.
	 */
	public function testBodyEditInADelegateFactoryTwoFilesFromTheConsumer(): void
	{
		$this->assertScenario('c7-delegate-body', [
			[
				'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
					'ScratchFormFactory.php',
					$this->formFactorySource("\t\t\$form->addCheckbox('factoryField');\n"),
				),
				'expect' => $this->dumps(
					'ctorField: string, childField: string, pairField: string',
					'ctorField: string, sharedField: string',
					'ctorField: string, grandField: string',
					'ctorField: string, traitField: string',
					'ctorField: string, factoryField: bool',
				),
				'reanalysed' => ['ScratchChildControl.php', 'ScratchFormFactory.php'],
			],
		]);
	}

	public function testBodyEditTwoClassesUpTheHierarchy(): void
	{
		$this->assertScenario('c8-grandparent-body', [
			[
				'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
					'ScratchGrandParentControl.php',
					$this->grandParentSource("\t\t\$form->addCheckbox('grandField');\n"),
				),
				'expect' => $this->dumps(
					'ctorField: string, childField: string, pairField: string',
					'ctorField: string, sharedField: string',
					'ctorField: string, grandField: bool',
					'ctorField: string, traitField: string',
					'ctorField: string, factoryField: string',
				),
			],
		]);
	}

}
