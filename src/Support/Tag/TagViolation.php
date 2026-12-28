<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

/**
 * Why a tag written in a docblock is not in effect, or not as written.
 */
final class TagViolation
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
