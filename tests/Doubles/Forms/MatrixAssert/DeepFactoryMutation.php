<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Forms\MatrixAssert;

use Nette\Application\UI\Form;
use Nette\Forms\Container;
use function assert;
use function OriPhpstan\Nette\Forms\Testing\assertComponent;

/**
 * Precedes the factories, so its reads are answered before their store entries exist: the trace follows both
 * factories through the property's declared class.
 */
final class DeepFactoryMutationReader
{

	private DeepMutatingFormFactory $factory;

	public function __construct(DeepMutatingFormFactory $factory)
	{
		$this->factory = $factory;
	}

	public function read(): void
	{
		$form = $this->factory->create();
		assertComponent($form['fromFactory'], 'Nette\Forms\Controls\TextInput');
		assertComponent($form['section'], <<<'OUTPUT'
			Nette\Forms\Container{
			  childInSection: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  inSection: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

}

class DeepMutatingFormFactory
{

	private DeepSectionFormFactory $inner;

	public function __construct(DeepSectionFormFactory $inner)
	{
		$this->inner = $inner;
	}

	public function create(): Form
	{
		$built = $this->inner->make();

		$section = $built->getComponent('section');
		assert($section instanceof Container);
		$section->addText('childInSection');

		return $built;
	}

}

class DeepSectionFormFactory
{

	public function make(): Form
	{
		$fresh = new Form();
		$fresh->addText('fromFactory');
		$sectionContainer = $fresh->addContainer('section');
		$sectionContainer->addText('inSection');

		return $fresh;
	}

}
