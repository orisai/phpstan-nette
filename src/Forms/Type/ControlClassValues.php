<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Type;

use DateTimeImmutable;
use Nette\Http\FileUpload;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\Accessory\AccessoryArrayListType;
use PHPStan\Type\Accessory\AccessoryNonEmptyStringType;
use PHPStan\Type\ArrayType;
use PHPStan\Type\BooleanType;
use PHPStan\Type\Constant\ConstantArrayType;
use PHPStan\Type\Constant\ConstantBooleanType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\FloatType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\IntersectionType;
use PHPStan\Type\MixedType;
use PHPStan\Type\NullType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function array_merge;
use function strlen;
use function strncmp;

/**
 * What getValue() of a nette/forms control class may return in any configuration of the control, and the values
 * isFilled() is false for.
 */
final class ControlClassValues
{

	private const NAMESPACE = 'Nette\\Forms\\';

	/**
	 * @return Type|null null for a class the table does not know (a custom control, a subclass outside nette/forms
	 *     overriding getValue() or setValue())
	 */
	public static function valueType(ClassReflection $class): ?Type
	{
		if (!self::declaredInPackage($class, 'getValue') || !self::declaredInPackage($class, 'setValue')) {
			return null;
		}

		foreach (array_merge([$class], $class->getParents()) as $level) {
			switch ($level->getName()) {
				case 'Nette\\Forms\\Controls\\TextBase':
				case 'Nette\\Forms\\Controls\\HiddenField':
					return TypeCombinator::union(
						new StringType(),
						new IntegerType(),
						new FloatType(),
						new BooleanType(),
						new ObjectType('Stringable'),
						new NullType(),
					);
				case 'Nette\\Forms\\Controls\\Checkbox':
					return new BooleanType();
				case 'Nette\\Forms\\Controls\\ChoiceControl':
					return TypeCombinator::union(new IntegerType(), new StringType(), new NullType());
				case 'Nette\\Forms\\Controls\\MultiChoiceControl':
					return TypeCombinator::intersect(
						new ArrayType(new IntegerType(), TypeCombinator::union(new IntegerType(), new StringType())),
						new AccessoryArrayListType(),
					);
				case 'Nette\\Forms\\Controls\\UploadControl':
					return TypeCombinator::union(
						new ObjectType(FileUpload::class),
						new ArrayType(new MixedType(), new ObjectType(FileUpload::class)),
						new NullType(),
					);
				case 'Nette\\Forms\\Controls\\DateTimeControl':
					return TypeCombinator::union(
						new ObjectType(DateTimeImmutable::class),
						new IntegerType(),
						new StringType(),
						new NullType(),
					);
				case 'Nette\\Forms\\Controls\\ColorPicker':
					return new IntersectionType([new StringType(), new AccessoryNonEmptyStringType()]);
			}
		}

		return null;
	}

	public static function emptyType(ClassReflection $class): ?Type
	{
		if (!self::declaredInPackage($class, 'getValue') || !self::declaredInPackage($class, 'isFilled')) {
			return null;
		}

		switch ($class->getNativeReflection()->getMethod('isFilled')->getDeclaringClass()->getName()) {
			case 'Nette\\Forms\\Controls\\Checkbox':
				return new ConstantBooleanType(false);
			case 'Nette\\Forms\\Controls\\ChoiceControl':
				return new NullType();
			case 'Nette\\Forms\\Controls\\MultiChoiceControl':
				return new ConstantArrayType([], []);
			case 'Nette\\Forms\\Controls\\UploadControl':
			case 'Nette\\Forms\\Controls\\Button':
				return TypeCombinator::union(new NullType(), new ConstantArrayType([], []));
			case 'Nette\\Forms\\Controls\\BaseControl':
				return TypeCombinator::union(new NullType(), new ConstantStringType(''), new ConstantArrayType([], []));
			default:
				return null; // @codeCoverageIgnore every isFilled() nette/forms declares is one of the cases
		}
	}

	private static function declaredInPackage(ClassReflection $class, string $method): bool
	{
		$native = $class->getNativeReflection();

		return strncmp($class->getName(), self::NAMESPACE, strlen(self::NAMESPACE)) === 0
			&& $native->hasMethod($method)
			&& strncmp(
				$native->getMethod($method)->getDeclaringClass()->getName(),
				self::NAMESPACE,
				strlen(self::NAMESPACE),
			) === 0;
	}

}
