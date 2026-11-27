<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Fixtures;

use Nette\Forms\Form;

interface TracedFormSource
{

	/**
	 * @return list<Form>
	 */
	public function forms(): array;

	/**
	 * @return mixed
	 */
	public function opaque();

}
