<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;

/**
 * The rows of the property-held form channel, whose persisted `prop:` shape key outlives the result cache; a trait puts
 * the builder in another file than the consumer.
 */
final class PropertyFormInvalidationTest extends FormsInvalidationMatrixCase
{

	private const HOLDER_DUMP_LINE = 14;

	private const HOLDER_SET_REQUIRED_LINE = 15;

	/**
	 * A control added to the builder's body, then to the held form class's constructor one file further out: the
	 * `prop:` entry depends on both files.
	 */
	public function testControlAddedToTheBuilderBody(): void
	{
		$this->assertScenario('p1-builder-body', [
			[
				'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
					'ScratchPropertyBuilder.php',
					$this->builderSource(
						"\t\t\$this->heldForm->addText('builtField');\n"
						. "\t\t\$this->heldForm->addText('addedField');\n",
					),
				),
				'expect' => [$this->heldDump('ctorField: string, builtField: string, addedField: string')],
			],
			[
				'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
					'ScratchPropertyForm.php',
					$this->heldFormSource("\t\t\$this->addCheckbox('ctorField');\n"),
				),
				'expect' => [$this->heldDump('ctorField: bool, builtField: string, addedField: string')],
			],
		]);
	}

	/** When the builder stops adding the field, the consumer's read becomes a noSuchComponent a warm run reports. */
	public function testControlRemovedFromTheBuilderBody(): void
	{
		$this->assertScenario('p2-builder-removal', [
			[
				'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
					'ScratchPropertyBuilder.php',
					$this->builderSource(''),
				),
				'expect' => [
					$this->heldDump('ctorField: string'),
					$this->missingComponent(
						'builtField',
						true,
						'ScratchPropertyHolder.php',
						self::HOLDER_SET_REQUIRED_LINE,
					),
				],
			],
			[
				'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
					'ScratchPropertyBuilder.php',
					$this->builderSource(),
				),
				'expect' => $this->seedErrors(),
			],
		]);
	}

	/**
	 * Flipping the property's visibility moves the shape from closed to open and back on a warm run, from a stored
	 * `prop:` entry the declaration edit invalidates.
	 */
	public function testPropertyVisibilityFlipsTheShapeOpen(): void
	{
		$this->assertScenario('p3-visibility', [
			[
				'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
					'ScratchPropertyHolder.php',
					$this->holderSource('public'),
				),
				'expect' => [$this->heldDump('ctorField: string, builtField: string, ...<mixed>')],
			],
			[
				'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
					'ScratchPropertyHolder.php',
					$this->holderSource(),
				),
				'expect' => $this->seedErrors(),
			],
		]);
	}

	/** A comment-only edit of the held form's file leaves the cache restored and re-analyses that file alone. */
	public function testCommentOnlyEditInTheHeldFormFileStaysGranular(): void
	{
		$this->assertScenario('p4-comment-only-form', [
			[
				'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
					'ScratchPropertyForm.php',
					$this->heldFormSource(
						"\t\t// the field every consumer of this form reads\n"
						. "\t\t\$this->addText('ctorField');\n",
					),
				),
				'expect' => $this->seedErrors(),
				'maxReanalysed' => 1,
			],
		]);
	}

	/**
	 * A comment-only edit of the builder trait's file: the cache stays restored and the third file untouched; the floor
	 * is 2, as PHPStan queues a trait's dependents on any change.
	 */
	public function testCommentOnlyEditInTheBuilderFileStaysGranular(): void
	{
		$this->assertScenario('p5-comment-only-builder', [
			[
				'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
					'ScratchPropertyBuilder.php',
					$this->builderSource(
						"\t\t// the field the holder's consumer reads\n"
						. "\t\t\$this->heldForm->addText('builtField');\n",
					),
				),
				'expect' => $this->seedErrors(),
				'maxReanalysed' => 2,
			],
		]);
	}

	/**
	 * @return list<string>
	 */
	protected function seedErrors(): array
	{
		return [$this->heldDump('ctorField: string, builtField: string')];
	}

	protected function seed(InvalidationScenario $scenario): void
	{
		$scenario->write('ScratchPropertyForm.php', $this->heldFormSource());
		$scenario->write('ScratchPropertyBuilder.php', $this->builderSource());
		$scenario->write('ScratchPropertyHolder.php', $this->holderSource());
	}

	private function heldDump(string $shape): string
	{
		return $this->valuesDump(self::HOLDER_DUMP_LINE, $shape, 'ScratchPropertyHolder.php');
	}

	private function heldFormSource(string $body = "\t\t\$this->addText('ctorField');\n"): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

/** @orisai-nette-component-generic */ class ScratchPropertyForm extends \Nette\Application\UI\Form
{

	public function __construct()
	{
		parent::__construct();
$body	}

}

PHP;
	}

	/**
	 * The binder in a trait: a body edit here is in a file the consumer never names, yet a body of the class declaring
	 * the private property.
	 */
	private function builderSource(string $body = "\t\t\$this->heldForm->addText('builtField');\n"): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

trait ScratchPropertyBuilder
{

	private function build(): void
	{
		\$this->heldForm = new ScratchPropertyForm();
$body	}

}

PHP;
	}

	private function holderSource(string $visibility = 'private'): string
	{
		// The visibility keyword is a single-line substitution, so no row can shift the two asserted consumer line
		// numbers.
		return <<<PHP
<?php declare(strict_types = 1);

use function OriPhpstan\Nette\Forms\Testing\dumpFormValues;

final class ScratchPropertyHolder
{

	use ScratchPropertyBuilder;

	$visibility ScratchPropertyForm \$heldForm;

	public function probe(): void
	{
		dumpFormValues(\$this->heldForm);
		\$this->heldForm['builtField']->setRequired();
	}

}

PHP;
	}

}
