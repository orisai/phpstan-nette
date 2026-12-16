<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link\Target;

use PHPStan\Reflection\ReflectionProvider;
use PHPStan\TrinaryLogic;
use PHPStan\Type\BenevolentUnionType;
use PHPStan\Type\Generic\TemplateMixedType;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\UnionType;
use function count;
use function explode;
use function in_array;
use function ltrim;
use function strpbrk;
use function strtolower;

/**
 * Whether a link argument converts to the type of the parameter receiving it, by nette/application's lossless
 * conversion: compatible, possibly (some values convert) or incompatible.
 */
final class ArgumentJudge
{

	public const COMPATIBLE = 'compatible';

	public const POSSIBLE = 'possible';

	public const INCOMPATIBLE = 'incompatible';

	private const SCALARS = ['string', 'int', 'float', 'bool', 'true', 'false'];

	private const TESTABLE = ['array', 'iterable', 'object', 'null', 'scalar', 'mixed', 'callable'];

	private ReflectionProvider $reflectionProvider;

	private bool $enumsConvert;

	private bool $checkExplicitMixed;

	private bool $checkImplicitMixed;

	private bool $checkBenevolentUnionTypes;

	/**
	 * @param bool $enumsConvert whether a scalar converts to a backed enum case (nette/application 3.3)
	 * @param bool $checkExplicitMixed PHPStan's parameter of the same name: an explicit mixed is judged, else it fits
	 * @param bool $checkImplicitMixed PHPStan's parameter of the same name: an implicit mixed is judged, else it fits
	 * @param bool $checkBenevolentUnionTypes PHPStan's parameter of the same name: a benevolent union is judged
	 *                                        by all its members, else by its best one
	 */
	public function __construct(
		ReflectionProvider $reflectionProvider,
		bool $enumsConvert,
		bool $checkExplicitMixed,
		bool $checkImplicitMixed,
		bool $checkBenevolentUnionTypes = false
	)
	{
		$this->reflectionProvider = $reflectionProvider;
		$this->enumsConvert = $enumsConvert;
		$this->checkExplicitMixed = $checkExplicitMixed;
		$this->checkImplicitMixed = $checkImplicitMixed;
		$this->checkBenevolentUnionTypes = $checkBenevolentUnionTypes;
	}

	/**
	 * @param Type $argument the argument without null, which Nette reads as a missing value
	 * @param string $type the parameter's type as Nette names it
	 * @return self::COMPATIBLE|self::POSSIBLE|self::INCOMPATIBLE
	 */
	public function judge(Type $argument, string $type): string
	{
		$members = explode('|', ltrim($type, '?'));
		$verdicts = [];
		foreach ($argument instanceof UnionType ? $argument->getTypes() : [$argument] as $part) {
			$verdicts[] = $this->uncheckedMixed($part) ? self::COMPATIBLE : $this->member($part, $members);
		}

		if (
			$argument instanceof BenevolentUnionType
			&& !$this->checkBenevolentUnionTypes
			&& in_array(self::COMPATIBLE, $verdicts, true)
		) {
			return self::COMPATIBLE;
		}

		if (!in_array(self::INCOMPATIBLE, $verdicts, true) && !in_array(self::POSSIBLE, $verdicts, true)) {
			return self::COMPATIBLE;
		}

		return in_array(self::COMPATIBLE, $verdicts, true) || in_array(self::POSSIBLE, $verdicts, true)
			? self::POSSIBLE
			: self::INCOMPATIBLE;
	}

	private function uncheckedMixed(Type $part): bool
	{
		if (!$part instanceof MixedType) {
			return false;
		}

		return $part instanceof TemplateMixedType || $part->isExplicitMixed()
			? !$this->checkExplicitMixed
			: !$this->checkImplicitMixed;
	}

	/**
	 * @param list<string> $members
	 * @return self::COMPATIBLE|self::POSSIBLE|self::INCOMPATIBLE
	 */
	private function member(Type $argument, array $members): string
	{
		$best = self::INCOMPATIBLE;
		foreach ($members as $member) {
			$verdict = $this->single($argument, $member);
			if ($verdict === self::COMPATIBLE) {
				return $verdict;
			}

			if ($verdict === self::POSSIBLE) {
				$best = $verdict;
			}
		}

		return $best;
	}

	/**
	 * @return self::COMPATIBLE|self::POSSIBLE|self::INCOMPATIBLE
	 */
	private function single(Type $argument, string $member): string
	{
		$name = strtolower($member);
		$values = $argument->getConstantScalarValues();
		if ($values !== [] && (in_array($name, self::SCALARS, true) || in_array($name, self::TESTABLE, true))) {
			$converted = 0;
			foreach ($values as $value) {
				$converted += NetteLinkRuntime::converts($value, $name) ? 1 : 0;
			}

			return $converted === 0
				? self::INCOMPATIBLE
				: ($converted === count(
					$values,
				) ? self::COMPATIBLE : self::POSSIBLE);
		}

		switch ($name) {
			case 'mixed':
				return self::COMPATIBLE;
			case 'callable':
				return self::INCOMPATIBLE;
			case 'scalar':
				return self::verdict($argument->isArray()->negate());
			case 'array':
				return self::verdict($argument->isArray());
			case 'iterable':
				return self::verdict($argument->isIterable());
			case 'object':
				return self::verdict($argument->isObject());
			case 'null':
				return self::verdict($argument->isNull());
		}

		if (in_array($name, self::SCALARS, true)) {
			return self::scalar($argument, $name);
		}

		return $this->instance($argument, $member);
	}

	/**
	 * @return self::COMPATIBLE|self::POSSIBLE|self::INCOMPATIBLE
	 */
	private static function scalar(Type $argument, string $name): string
	{
		$scalar = $argument->isScalar();
		if ($scalar->no()) {
			return self::INCOMPATIBLE;
		}

		if (!$scalar->yes()) {
			return self::POSSIBLE;
		}

		if ($name === 'string') {
			return self::COMPATIBLE;
		}

		$number = $name === 'int' || $name === 'float';
		if ($argument->isBoolean()->yes()) {
			return $number || $name === 'bool' ? self::COMPATIBLE : self::POSSIBLE;
		}

		if ($argument->isInteger()->yes()) {
			return $number ? self::COMPATIBLE : self::POSSIBLE;
		}

		if ($argument->isFloat()->yes()) {
			return $name === 'float' ? self::COMPATIBLE : self::POSSIBLE;
		}

		return $number && $argument->isNumericString()->yes() ? self::COMPATIBLE : self::POSSIBLE;
	}

	/**
	 * @return self::COMPATIBLE|self::POSSIBLE|self::INCOMPATIBLE
	 */
	private function instance(Type $argument, string $class): string
	{
		if (strpbrk($class, '&()') !== false) {
			return self::INCOMPATIBLE;
		}

		if (
			in_array(strtolower($class), ['self', 'static', 'parent'], true)
			|| !$this->reflectionProvider->hasClass($class)
		) {
			return self::POSSIBLE;
		}

		if ($argument->isObject()->no()) {
			$reflection = $this->reflectionProvider->getClass($class);
			$enum = $this->enumsConvert && $reflection->isBackedEnum();

			return $enum && !$argument->isScalar()->no() ? self::POSSIBLE : self::INCOMPATIBLE;
		}

		$accepts = (new ObjectType($class))->isSuperTypeOf($argument);

		return $accepts->yes() ? self::COMPATIBLE : ($accepts->no() ? self::INCOMPATIBLE : self::POSSIBLE);
	}

	/**
	 * @return self::COMPATIBLE|self::POSSIBLE|self::INCOMPATIBLE
	 */
	private static function verdict(TrinaryLogic $logic): string
	{
		return $logic->yes() ? self::COMPATIBLE : ($logic->no() ? self::INCOMPATIBLE : self::POSSIBLE);
	}

}
