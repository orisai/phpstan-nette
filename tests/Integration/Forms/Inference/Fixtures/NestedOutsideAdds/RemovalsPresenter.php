<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Inference\Fixtures\NestedOutsideAdds;

final class RemovalsPresenter extends RemovedFieldsPresenter
{

	public function handleRead(string $name): void
	{
		$this['kept']['rep'][1]['first']; // none
		isset($this['kept']['rep'][1]['first']); // always
		$this['literal']['rep'][0]['first']; // possible
		$this['literal']['rep'][1]['first']; // possible
		$this['literal']['rep'][$name]['first']; // possible
		isset($this['literal']['rep'][0]['first']); // none
		isset($this['literal']['rep'][1]['first']); // none
		$this['literal']['rep'][1]['second']; // none
		isset($this['literal']['rep'][1]['second']); // always
		$this['literal']['rep'][1]['nope']; // missing
		$this['component']['rep'][1]['first']; // possible
		isset($this['component']['rep'][1]['first']); // none
		$this['component']['rep'][1]['second']; // none
		$this['iterated']['rep'][1]['first']; // possible
		isset($this['iterated']['rep'][1]['first']); // none
		$this['iterated']['rep'][1]['second']; // none
		$this['conditional']['rep'][1]['first']; // possible
		$this['conditional']['rep'][1]['second']; // none
		$this['computed']['rep'][1]['first']; // possible
		$this['computed']['rep'][1]['second']; // possible
		$this['computed']['rep'][1]['nope']; // missing
		$this['handed']['rep'][1]['stripped']; // possible
		isset($this['handed']['rep'][1]['stripped']); // none
		$this['handed']['rep'][1]['second']; // none
		$this['below']['rep'][1]['in']['third']; // possible
		$this['below']['rep'][1]['in']['fourth']; // none
		$this['below']['rep'][1]['first']; // none
		isset($this['belowEach']['rep'][1]['in']['third']); // none
		$this['belowEach']['rep'][1]['in']['third']; // possible
		$this['belowEach']['rep'][1]['in']['fourth']; // none
		$this['nested']['rep'][1]['inner'][2]['fifth']; // possible
		$this['nested']['rep'][1]['inner'][2]['sixth']; // none
		$this['computedBelow']['rep'][1]['in']['third']; // possible
		$this['computedBelow']['rep'][1]['in']['fourth']; // none
		$this['container']['rep'][1]['in']; // possible
		$this['each']['rep'][1]['first']; // possible
		$this['each']['rep'][1]['in']; // possible
	}

}
