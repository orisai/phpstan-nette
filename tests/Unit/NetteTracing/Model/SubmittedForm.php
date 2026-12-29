<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\NetteTracing\Model;

use Nette\Forms\Form;

/**
 * @orisai-nette-component-scope anyone any
 */
final class SubmittedForm extends Form
{

	public const TRACKER = '_form_';

	/** @var array<string, mixed>|null */
	private ?array $data;

	/**
	 * @param array<string, mixed>|null $data
	 */
	public function __construct(?array $data)
	{
		parent::__construct();
		$this->data = $data;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	protected function receiveHttpData(): ?array
	{
		return $this->data;
	}

}
