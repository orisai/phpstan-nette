<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures;

use Nette\Forms\Form;

/**
 * @orisai-nette-component-scope anyone any
 */
final class ParitySubmittedForm extends Form
{

	/** @var array<mixed>|null */
	private ?array $httpData;

	/** @param array<mixed>|null $httpData */
	public function __construct(?array $httpData)
	{
		parent::__construct();
		$this->httpData = $httpData;
	}

	/** @return array<mixed>|null */
	protected function receiveHttpData(): ?array
	{
		return $this->httpData;
	}

}
