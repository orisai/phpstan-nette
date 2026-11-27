<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\FactoryService;

use Nette\Application\UI\Control;
use Nette\Forms\Container;

final class FilterControl extends Control
{

	private ServiceFormFactory $formFactory;

	/** @var list<array{variable: string, name: string}> */
	private array $filters;

	/**
	 * @param list<array{variable: string, name: string}> $filters
	 */
	public function __construct(ServiceFormFactory $formFactory, array $filters)
	{
		$this->formFactory = $formFactory;
		$this->filters = $filters;
	}

	public function render(): void
	{
		$this->template->setFile(__DIR__ . '/FilterControl.latte');
		$this->template->render();
	}

	protected function createComponentReservationsForm(): ServiceForm
	{
		$form = $this->formFactory->createForm();
		$reservation = $form->addContainer('reservation');
		$reservation->addText('name');
		$this->addFilters($form->addContainer('filter'));
		$form->addSubmit('send');

		return $form;
	}

	private function addFilters(Container $container): void
	{
		foreach ($this->filters as $filter) {
			$container->addSelect($filter['variable'], $filter['name'], []);
		}
	}

}
