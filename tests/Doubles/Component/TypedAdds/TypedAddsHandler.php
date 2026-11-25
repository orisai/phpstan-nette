<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\TypedAdds;

use Nette\Application\UI\Control;
use Nette\Application\UI\Presenter;
use Nette\ComponentModel\IComponent;
use Nette\DI\Container;
use Nette\Forms\Controls\TextInput;
use Nette\Forms\Form;
use Nette\Http\IRequest;
use Nette\Forms\Controls\SelectBox;
use Nette\Utils\Html;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use ReflectionClass;
use ReflectionProperty;
use Tests\OriPhpstan\Nette\Doubles\Component\Adds\Packages\Related\RelatedStore;
use Tests\OriPhpstan\Nette\Doubles\Component\Adds\Packages\Unrelated\UnrelatedStore;
use Tests\OriPhpstan\Nette\Doubles\Component\Adds\VendorEvents;
use Tests\OriPhpstan\Nette\Doubles\Component\Adds\VendorSheet;
use function is_string;

final class TypedAddsHandler
{

	private VendorSheet $sheet;

	private Container $container;

	public function __construct(VendorSheet $sheet, Container $container)
	{
		$this->sheet = $sheet;
		$this->container = $container;
	}

	/**
	 * @param mixed $value
	 */
	public function narrowed($value): void
	{
		if (is_string($value)) {
			$this->sheet->setValue($value);
		}
	}

	/**
	 * @param mixed $value
	 */
	public function wide($value): void
	{
		$this->sheet->setValue($value);
	}

	public function serviceChain(TypedAddsPresenter $presenter, string $label): void
	{
		$this->container->getByType(VendorSheet::class)->setValue($presenter);
		$this->container->getByType(VendorSheet::class)->setValue($label);
	}

	/**
	 * @param mixed $target
	 */
	public function documented($target): void
	{
		/** @var VendorSheet $target */
		$target['outside'] = new Control();
	}

	public function reflected(TypedAddsPresenter $presenter): void
	{
		new ReflectionClass($presenter);
		(new ReflectionProperty(Presenter::class, 'request'))->getValue($presenter);
		(new ReflectionProperty(Presenter::class, 'request'))->setValue($presenter, null);
	}

	public function modelled(TypedAddsPresenter $presenter, VendorSheet $sheet): void
	{
		$sheet->each($presenter);
		$sheet->merged($presenter);
		Html::el('a')->title($presenter);
		(new VendorEvents())->onDone($presenter);
		Helpers::formField($presenter);
	}

	public function children(Control $control): void
	{
		$control['grid']->addComponent(new Control(), 'outside');
		foreach ($control->getComponents() as $child) {
			$this->sheet->setValue($child);
		}

		$this->sheet->setValue($control->offsetGet('grid'));
		$this->sheet->setValue($control->getComponent('grid'));
	}

	public function dataGetters(Form $form, TextInput $input, TypedAddsInput $own, Html $element, IRequest $request): void
	{
		$this->sheet->setValue($form->getValues());
		$this->sheet->setValue($form->getUntrustedValues());
		$this->sheet->setValue($input->getValue());
		$this->sheet->setValue($input->value);
		$this->sheet->setValue($element->getTitle());
		$this->sheet->setValue($request->getPost('x'));
		$this->sheet->setValue($own->getValue());
	}

	public function explicitParameter(TypedAddsPresenter $presenter): void
	{
		$this->sheet->setData($presenter);
	}

	public function packaged(TypedAddsPresenter $presenter, UnrelatedStore $unrelated, RelatedStore $related): void
	{
		$unrelated->store($presenter);
		$related->store($presenter);
	}

	public function narrowedReceiver(TypedAddsPresenter $presenter, IComponent $select): void
	{
		if ($select instanceof SelectBox) {
			$select->setOption('presenter', $presenter);
		}
	}

	/**
	 * @param array<string, mixed> $data
	 */
	public function extracted(array $data): void
	{
		$value = 'text';
		extract($data);
		$this->sheet->setValue($value);
	}

}
