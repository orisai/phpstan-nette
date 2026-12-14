<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Shape;

use OriPhpstan\Nette\Component\Shape\Certainty;
use function sprintf;

/**
 * A submit button with a validation scope: when it submits the form, getValues() reads only the controls of its
 * scope.
 */
final class ScopedSubmitter
{

	private string $key;

	private ?string $name;

	/** @var list<string> */
	private array $variables;

	private string $buttonClass;

	private string $endsRequest;

	private bool $clearsOnSuccess;

	private int $line;

	private bool $scopeKnown;

	/**
	 * @param list<string> $variables
	 */
	public function __construct(
		?string $name,
		array $variables,
		string $buttonClass,
		string $endsRequest,
		bool $clearsOnSuccess,
		int $line,
		bool $scopeKnown
	)
	{
		$this->key = ($name ?? '') . '@' . $line;
		$this->name = $name;
		$this->variables = $variables;
		$this->buttonClass = $buttonClass;
		$this->endsRequest = $endsRequest;
		$this->clearsOnSuccess = $clearsOnSuccess;
		$this->line = $line;
		$this->scopeKnown = $scopeKnown;
	}

	public function getKey(): string
	{
		return $this->key;
	}

	public function getName(): ?string
	{
		return $this->name;
	}

	/** @return list<string> */
	public function getVariables(): array
	{
		return $this->variables;
	}

	public function getButtonClass(): string
	{
		return $this->buttonClass;
	}

	/**
	 * False when a scope's controls cannot be read: a control left out of the shape's reading may still be in it.
	 */
	public function isScopeKnown(): bool
	{
		return $this->scopeKnown;
	}

	/**
	 * Whether onSuccess may run after the button's click handlers: none ends the request on every path or empties
	 * the form's onSuccess.
	 */
	public function reachesOnSuccess(): bool
	{
		return $this->endsRequest !== Certainty::HAPPENS && !$this->clearsOnSuccess;
	}

	public function describe(): string
	{
		return $this->name === null
			? sprintf('the button on line %d', $this->line)
			: sprintf("button '%s' (line %d)", $this->name, $this->line);
	}

}
