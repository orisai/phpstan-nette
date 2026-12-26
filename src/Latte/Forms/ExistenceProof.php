<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Forms;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
use function array_slice;
use function count;

/**
 * A component an existence check proves: its path from the form (or the region) around the check, or from the renderer.
 *
 * @phpstan-type ExistenceProofData array{base: self::*, path: list<string>}
 */
final class ExistenceProof
{

	public const PLACE = 'place';

	public const RENDERER = 'renderer';

	/** @var self::* */
	private string $base;

	/** @var list<string> */
	private array $path;

	/**
	 * @param self::* $base
	 * @param list<string> $path
	 */
	public function __construct(string $base, array $path)
	{
		$this->base = $base;
		$this->path = $path;
	}

	/**
	 * @param ExistenceProofData $data
	 */
	public static function fromArray(array $data): self
	{
		return new self($data['base'], $data['path']);
	}

	/**
	 * @return ExistenceProofData
	 */
	public function toArray(): array
	{
		return ['base' => $this->base, 'path' => $this->path];
	}

	/**
	 * The proof for a form of the renderer, the place at the containers in it.
	 *
	 * @param string|null $formName null for a form not opened by its name
	 * @param list<string> $containerPath
	 */
	public function inForm(?string $formName, array $containerPath): ?self
	{
		if ($this->base === self::PLACE) {
			return $containerPath === [] ? $this : new self(self::PLACE, [...$containerPath, ...$this->path]);
		}

		if ($formName === null) {
			return null;
		}

		$form = ComponentPath::split($formName);

		return count($this->path) > count($form) && array_slice($this->path, 0, count($form)) === $form
			? new self(self::PLACE, array_slice($this->path, count($form)))
			: null;
	}

	/**
	 * Whether one of the proofs of a form proves the component at the path from it: a component proves those holding it.
	 *
	 * @param list<self> $proofs
	 * @param list<string> $path
	 */
	public static function anyCovers(array $proofs, array $path): bool
	{
		foreach ($proofs as $proof) {
			if ($proof->base === self::PLACE && array_slice($proof->path, 0, count($path)) === $path) {
				return true;
			}
		}

		return false;
	}

}
