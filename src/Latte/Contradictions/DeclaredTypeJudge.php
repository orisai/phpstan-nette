<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Contradictions;

use OriPhpstan\Nette\Latte\Bridge\Tracing\ScopeValueTyper;
use PHPStan\Rules\RuleLevelHelper;
use PHPStan\Type\MixedType;
use PHPStan\Type\NeverType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeTraverser;

/**
 * Whether a declared type accepts a value, as strictly as the rule level compares an argument with its parameter.
 */
final class DeclaredTypeJudge
{

	public const FITS = 'fits';

	public const MAY_NOT_FIT = 'mayNotFit';

	public const CONTRADICTS = 'contradicts';

	public const UNKNOWN = 'unknown';

	private RuleLevelHelper $ruleLevelHelper;

	public function __construct(RuleLevelHelper $ruleLevelHelper)
	{
		$this->ruleLevelHelper = $ruleLevelHelper;
	}

	/**
	 * @return self::*
	 */
	public function judge(Type $declared, Type $value): string
	{
		if ($value instanceof NeverType) {
			return self::UNKNOWN;
		}

		$excluded = $declared->isSuperTypeOf($value)->no();
		if (ScopeValueTyper::isUnstated($value)) {
			return $excluded ? self::CONTRADICTS : self::UNKNOWN;
		}

		if ($this->ruleLevelHelper->accepts($declared, $value, true)->result) {
			return self::FITS;
		}

		return $excluded ? self::CONTRADICTS : self::MAY_NOT_FIT;
	}

	/**
	 * Whether the type is mixed or holds one, which a template may have for a value nothing states.
	 */
	public static function holdsMixed(Type $type): bool
	{
		$holds = false;
		TypeTraverser::map($type, static function (Type $type, callable $traverse) use (&$holds): Type {
			$holds = $holds || $type instanceof MixedType;

			return $traverse($type);
		});

		return $holds;
	}

}
