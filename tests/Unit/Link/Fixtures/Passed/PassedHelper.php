<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Passed;

use Nette\Application\UI\Presenter;

class PassedHelper
{

	public static function named(int $count, Presenter $presenter): void
	{
		$presenter->getParameter('named');
	}

	public function viaParameter(PassedHelper $other, Presenter $presenter): void
	{
		$other->read($presenter);
	}

	public function viaMethod(Presenter $presenter): void
	{
		$this->self()->read($presenter);
	}

	public function read(Presenter $presenter): void
	{
		$presenter->getParameter('read');
	}

	/**
	 * @param mixed $untyped
	 */
	public function untyped($untyped, Presenter $presenter): void
	{
		$untyped->read($presenter);
	}

	public function variadic(Presenter ...$presenters): void
	{
	}

	public function nothing(): void
	{
	}

	public function dynamicRead(Presenter $presenter, string $method): void
	{
		$presenter->$method('x');
	}

	public function dynamicName(Presenter $presenter, string $name): void
	{
		$presenter->getParameter($name);
	}

	public function request(Presenter $presenter): void
	{
		$request = $presenter->getRequest();
	}

	/**
	 * @return list<Presenter>
	 */
	public function listed(Presenter $presenter): array
	{
		return [$presenter];
	}

	public function assigned(Presenter $presenter, \stdClass $holder): void
	{
		$holder->presenter = $presenter;
	}

	public function unpacked(Presenter $presenter): void
	{
		passed_read(...$presenter);
	}

	private function self(): self
	{
		return $this;
	}

}
