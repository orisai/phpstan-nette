<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Declarations;

use OriPhpstan\Nette\Latte\Bridge\Tracing\ScopeValueTyper;
use OriPhpstan\Nette\Latte\Postprocess\DeclarationInjector;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\VerbosityLevel;
use Throwable;
use function array_key_exists;
use function array_keys;
use function count;
use function sort;
use function strpos;
use const SORT_STRING;

// The union of type descriptions joined from several renders, paths or arguments, as one normalised description:
// PHPStan's union of the types they describe in its precise description, so `0` and `int` are `int`, in an order
// that does not depend on the order of the renders. Descriptions PHPStan cannot read, or a union its description
// cannot spell back, are joined as written.
final class TypeDescriptionUnion
{

	private TypeStringResolver $resolver;

	/** @var array<string, Type|null> */
	private array $types = [];

	public function __construct(TypeStringResolver $resolver)
	{
		$this->resolver = $resolver;
	}

	/**
	 * @param array<array-key, true> $descriptions
	 */
	public function ofKeys(array $descriptions): string
	{
		$list = [];
		foreach (array_keys($descriptions) as $description) {
			$list[] = (string) $description;
		}

		return $this->of($list);
	}

	/**
	 * @param list<string> $descriptions
	 */
	public function of(array $descriptions): string
	{
		sort($descriptions, SORT_STRING);
		if (count($descriptions) === 1) {
			return $descriptions[0];
		}

		$types = [];
		foreach ($descriptions as $description) {
			$type = $this->type($description);
			if ($type === null) {
				return DeclarationInjector::flatUnion($descriptions);
			}

			$types[] = $type;
		}

		$joined = TypeCombinator::union(...$types);
		$union = $joined->describe(VerbosityLevel::precise());

		return strpos($union, '*') === false
			&& strpos($union, '@') === false
			&& PhpDocTypeQualifier::parse($union) !== null
			&& ScopeValueTyper::readsBack($union, $joined, $this->resolver)
			? $union
			: DeclarationInjector::flatUnion($descriptions);
	}

	private function type(string $description): ?Type
	{
		if (array_key_exists($description, $this->types)) {
			return $this->types[$description];
		}

		try {
			$type = $this->resolver->resolve($description);
		} catch (Throwable $e) {
			$type = null;
		}

		return $this->types[$description] = $type;
	}

}
