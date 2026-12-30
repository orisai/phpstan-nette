<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Inference\Fixtures\NestedOutsideAdds;

final class SubControl extends BaseControl
{

	public function handleAdd(): void
	{
		$this['form']['in']->addText('sub');
	}

	public function handleAddThroughGetter(): void
	{
		$this->container()->addText('subGetter');
	}

	public function renderSub(): void
	{
		$this['form']['in']['sub']; // possible
		$this['form']['in']['subGetter']; // possible
		$this['form']['in']['nope']; // missing
	}

}
