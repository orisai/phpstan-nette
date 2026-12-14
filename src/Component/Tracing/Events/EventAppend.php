<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing\Events;

/**
 * One handler a first-party method appends to an event of an object other than `$this`.
 */
final class EventAppend
{

	private string $file;

	private string $class;

	private string $method;

	private int $line;

	private string $event;

	/** @var list<list<string>> */
	private array $origins;

	private int $handler;

	private ?string $variable;

	/**
	 * @param list<list<string>> $origins
	 */
	public function __construct(
		string $file,
		string $class,
		string $method,
		int $line,
		string $event,
		array $origins,
		int $handler,
		?string $variable
	)
	{
		$this->file = $file;
		$this->class = $class;
		$this->method = $method;
		$this->line = $line;
		$this->event = $event;
		$this->origins = $origins;
		$this->handler = $handler;
		$this->variable = $variable;
	}

	/**
	 * @param array<mixed> $data
	 */
	public static function fromArray(string $file, array $data): self
	{
		/** @var array{string, string, int, string, list<list<string>>, int, string|null} $data */
		return new self($file, $data[0], $data[1], $data[2], $data[3], $data[4], $data[5], $data[6]);
	}

	public function getFile(): string
	{
		return $this->file;
	}

	public function getClass(): string
	{
		return $this->class;
	}

	public function getMethod(): string
	{
		return $this->method;
	}

	public function getLine(): int
	{
		return $this->line;
	}

	public function getEvent(): string
	{
		return $this->event;
	}

	/**
	 * @return list<list<string>>
	 */
	public function getOrigins(): array
	{
		return $this->origins;
	}

	/**
	 * The position the handler expression starts at in the file.
	 */
	public function getHandler(): int
	{
		return $this->handler;
	}

	/**
	 * The variable of the appending method holding the object appended to.
	 */
	public function getVariable(): ?string
	{
		return $this->variable;
	}

	/**
	 * @return array{string, string, int, string, list<list<string>>, int, string|null}
	 */
	public function toArray(): array
	{
		return [$this->class, $this->method, $this->line, $this->event, $this->origins, $this->handler, $this->variable];
	}

}
