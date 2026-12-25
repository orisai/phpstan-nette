<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Declarations;

use OriPhpstan\Nette\Latte\Bridge\Tracing\ScopeValueTyper;
use OriPhpstan\Nette\Support\HandedType;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\TypeTraverser;
use PHPStan\Type\UnionType;
use function count;
use function preg_quote;
use function preg_replace;
use function strpos;

/**
 * Descriptions of variables a template gets that hold a HandedType; every other description passes unchanged.
 */
final class HandedTypeDescriptions
{

	private TypeStringResolver $resolver;

	/** @var array<string, string> */
	private array $changed = [];

	public function __construct(TypeStringResolver $resolver)
	{
		$this->resolver = $resolver;
	}

	public static function isHanded(string $description): bool
	{
		return strpos($description, HandedType::class) !== false;
	}

	/**
	 * The description for people: a handed type by its class.
	 */
	public static function readable(string $description): string
	{
		return self::isHanded($description)
			? (string) preg_replace(
				'~\\\\?' . preg_quote(HandedType::class, '~') . '<\\\\?([^,<>]+), \'[^\']*\'>~',
				'$1',
				$description,
			)
			: $description;
	}

	/**
	 * @param string $renderer the class handing the value to the template
	 */
	public function ofRenderer(string $description, string $renderer): string
	{
		return $this->map(
			$description,
			'of ' . $renderer,
			static fn (HandedType $type): Type => $type->ofRenderer($renderer),
		);
	}

	/**
	 * The variable where code not followed may give it another value.
	 */
	public function replaceable(string $description): string
	{
		return $this->map($description, 'replaceable', static fn (HandedType $type): Type => $type->replaceable());
	}

	/**
	 * The declared type of a variable holding a value: what the value knows more is kept under the declared class, where
	 * the declaration accepts the value.
	 */
	public function declared(string $declared, string $value): string
	{
		if (!self::isHanded($value)) {
			return $declared;
		}

		$declaredType = $this->resolver->resolve($declared);
		$members = self::members($declaredType);
		$refined = [];
		$used = [];
		foreach (self::members($this->resolver->resolve($value)) as $held) {
			if ($held->isNull()->yes()) {
				continue;
			}

			// The declaration is reported as contradicted by such a value, and holds for the others.
			if ($declaredType->isSuperTypeOf($held)->no()) {
				continue;
			}

			$at = $held instanceof HandedType ? self::accepting($members, $held) : null;
			if ($at === null) {
				return $declared;
			}

			$used[$at] = true;
			$refined[] = $held->declaredAs($members[$at]->getObjectClassNames()[0]);
		}

		if ($refined === []) {
			return $declared;
		}

		foreach ($members as $at => $member) {
			if (!isset($used[$at])) {
				$refined[] = $member;
			}
		}

		return ScopeValueTyper::spell(TypeCombinator::union(...$refined));
	}

	/**
	 * @param array<int, Type> $members
	 * @param Type&HandedType $held
	 */
	private static function accepting(array $members, Type $held): ?int
	{
		foreach ($members as $at => $member) {
			if (count($member->getObjectClassNames()) === 1 && $member->isSuperTypeOf($held)->yes()) {
				return $at;
			}
		}

		return null;
	}

	/**
	 * @return array<int, Type>
	 */
	private static function members(Type $type): array
	{
		return $type instanceof UnionType ? $type->getTypes() : [$type];
	}

	/**
	 * @param callable(HandedType): Type $change
	 */
	private function map(string $description, string $how, callable $change): string
	{
		return self::isHanded($description)
			? $this->changed[$how . "\0" . $description] ??= ScopeValueTyper::spell(TypeTraverser::map(
				$this->resolver->resolve($description),
				static fn (Type $type, callable $traverse): Type => $type instanceof HandedType
					? $change($type)
					: $traverse($type),
			))
			: $description;
	}

}
