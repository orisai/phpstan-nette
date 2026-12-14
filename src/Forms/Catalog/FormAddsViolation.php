<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog;

/**
 * A reason one `@orisai-nette-form-adds` occurrence was rejected and dropped by the reader, for the rule to report.
 */
final class FormAddsViolation
{

	private string $identifier;

	private string $message;

	private ?string $tip;

	public function __construct(string $identifier, string $message, ?string $tip = null)
	{
		$this->identifier = $identifier;
		$this->message = $message;
		$this->tip = $tip;
	}

	public function getIdentifier(): string
	{
		return $this->identifier;
	}

	public function getMessage(): string
	{
		return $this->message;
	}

	public function getTip(): ?string
	{
		return $this->tip;
	}

}
