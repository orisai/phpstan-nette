<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Postprocess\Eliminator;

use PhpParser\Node\Expr;
use PhpParser\Node\Scalar\String_;
use function array_pop;
use function count;

/**
 * The forms and containers open where the traversal of a method stands.
 *
 * @phpstan-type OpenScope array{method: self, form: bool, name: String_|null, outside: bool, containers: list<Expr>}
 */
final class FormScopes
{

	/** Node attribute of a call reading a component from the innermost scope, an OpenScope. */
	public const ATTRIBUTE = 'latte.openFormScope';

	private const FORM = 'form';

	private const CONTAINER = 'container';

	private const UNKNOWN = 'unknown';

	/** @var list<array{self::FORM|self::CONTAINER|self::UNKNOWN, Expr|null}> */
	private array $scopes = [];

	/** The number of scopes open with the form `$form` is, 0 for none. */
	private int $form = 0;

	/** Whether a scope of another method was closed. */
	private bool $lost = false;

	private bool $nested = false;

	/**
	 * @param Expr|null $name the name the form is opened by
	 */
	public function openForm(?Expr $name): void
	{
		$this->nested = $this->nested || $this->scopes !== [];
		$this->scopes[] = [self::FORM, $name];
		$this->form = count($this->scopes);
	}

	public function openContainer(Expr $name): void
	{
		$this->scopes[] = [self::CONTAINER, $name];
	}

	public function openUnknown(): void
	{
		$this->scopes[] = [self::UNKNOWN, null];
	}

	public function close(): void
	{
		$this->form = $this->form === count($this->scopes) ? 0 : $this->form;
		$this->lost = array_pop($this->scopes) === null || $this->lost;
	}

	/** Notes another value of `$form`. */
	public function writeForm(): void
	{
		$this->form = 0;
	}

	/** Whether a form is opened in another one, after which `$form` is either, by the version of nette/forms. */
	public function hasNestedForm(): bool
	{
		return $this->nested;
	}

	/**
	 * @return OpenScope|null the scopes of the method, whether `$form` is the innermost form, the constant name it is
	 *   opened by, whether none is open and the names of the containers open in it; null for a scope that is not known
	 */
	public function current(): ?array
	{
		$containers = [];
		$at = count($this->scopes);
		while ($at > 0 && $this->scopes[$at - 1][0] === self::CONTAINER) {
			$at--;
			$name = $this->scopes[$at][1];
			if ($name !== null) {
				$containers = [$name, ...$containers];
			}
		}

		$form = $this->scopes[$at - 1] ?? null;
		if ($this->lost || ($form !== null && $form[0] === self::UNKNOWN)) {
			return null;
		}

		return [
			'method' => $this,
			'form' => $form !== null && $this->form === $at,
			'name' => $form !== null && $form[1] instanceof String_ ? $form[1] : null,
			'outside' => $form === null,
			'containers' => $containers,
		];
	}

}
