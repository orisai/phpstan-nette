<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog\Stub;

use Nette\Forms\Container;
use OriPhpstan\Nette\Forms\Catalog\ComponentClassName;
use OriPhpstan\Nette\Forms\Catalog\ControlAcceptedTypeResolver;
use OriPhpstan\Nette\Support\Tag\TagOperands;
use OriPhpstan\Nette\Support\Tag\TagViolation;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ExtendedMethodReflection;
use function count;
use function explode;
use function is_bool;
use function ltrim;
use function preg_match;
use function preg_split;
use function sprintf;
use function strpos;
use function substr;
use function trim;

/**
 * What is wrong with the operands of the method tags of the forms area but adds.
 */
final class FormTagViolations
{

	public const RuleCast = '@orisai-nette-form-rule-cast';

	public const WriteSpec = '@orisai-nette-form-write-spec';

	private const Grammar = [
		ModifierTag::Name => 'nullable|required',
		ReadByArgTag::Name => '<key>=<type>; *=<type>',
		ReplicatorTag::Name => '<factoryArgument> [ContainerClass]',
		self::RuleCast => '<rule> <readType> <writeSpec>',
		self::WriteSpec => '<spec>',
	];

	private ControlAnnotationValueTypeReader $reader;

	public function __construct(ControlAnnotationValueTypeReader $reader)
	{
		$this->reader = $reader;
	}

	/**
	 * @return list<TagViolation>
	 */
	public function ofMethod(string $tag, string $docComment, ExtendedMethodReflection $method, bool $inCatalog): array
	{
		$operands = (string) TagOperands::first($tag, $docComment);
		$origin = $tag . ' on ' . $method->getDeclaringClass()->getName() . '::' . $method->getName() . '()';
		if ($tag === ModifierTag::Name) {
			return ModifierTag::effectOf($docComment) === null
				? [self::malformed($tag, $origin, self::named($operands) . ' is neither nullable nor required')]
				: [];
		}

		if ($tag === ReadByArgTag::Name) {
			return $this->ofReadByArg($operands, $origin);
		}

		if ($tag === ReplicatorTag::Name) {
			return $this->ofReplicator($operands, $origin, $inCatalog ? null : $method, $inCatalog);
		}

		if ($tag === self::RuleCast) {
			return $this->ofRuleCast($operands, $origin);
		}

		return $tag === self::WriteSpec
			? $this->ofWriteSpec($tag, TagOperands::firstWord($tag, $docComment), $origin)
			: [];
	}

	/**
	 * @return list<TagViolation>
	 */
	public function ofReplicatorClass(string $docComment, ClassReflection $class): array
	{
		return $this->ofReplicator(
			(string) TagOperands::first(ReplicatorTag::Name, $docComment),
			ReplicatorTag::Name . ' on ' . $class->getName(),
			null,
			false,
		);
	}

	/**
	 * @return list<TagViolation>
	 */
	private function ofReadByArg(string $operands, string $origin): array
	{
		$violations = [];
		$keys = [];
		foreach (explode(';', $operands) as $entry) {
			if (trim($entry) === '' && $keys !== []) {
				continue;
			}

			$pair = explode('=', $entry, 2);
			$key = trim($pair[0]);
			if (count($pair) !== 2 || $key === '') {
				$violations[] = self::malformed(
					ReadByArgTag::Name,
					$origin,
					self::named(trim($entry)) . ' is no <key>=<type>',
				);

				continue;
			}

			$literal = $this->reader->literalOfKey($key);
			if ($literal === null) {
				$violations[] = self::malformed(
					ReadByArgTag::Name,
					$origin,
					$key . ' is no string constant of an existing class',
				);
			} elseif (isset($keys[$literal])) {
				$violations[] = self::malformed(
					ReadByArgTag::Name,
					$origin,
					'argument ' . $key . ' is given a type twice',
				);
			}

			$keys[$literal ?? $key] = true;
			$violations = [...$violations, ...$this->ofType(ReadByArgTag::Name, trim($pair[1]), $origin)];
		}

		return $violations;
	}

	/**
	 * @param ExtendedMethodReflection|null $method the add method, null where the tag names the argument of others
	 * @return list<TagViolation>
	 */
	private function ofReplicator(
		string $operands,
		string $origin,
		?ExtendedMethodReflection $method,
		bool $inCatalog
	): array
	{
		if (preg_match(ReplicatorTag::Operands, $operands, $m) !== 1) {
			return [self::malformed(ReplicatorTag::Name, $origin, self::named($operands) . ' is no argument position')];
		}

		$violations = [];
		$position = (int) $m[1];
		if ($method !== null) {
			$variant = $method->getVariants()[0];
			if (!$variant->isVariadic() && !isset($variant->getParameters()[$position])) {
				$violations[] = new TagViolation(
					'orisai.nette.forms.unknownParameter',
					sprintf(
						'%s names argument %d, which the method does not declare; the first one is 0.',
						$origin,
						$position,
					),
				);
			}
		}

		if (isset($m[2])) {
			return [...$violations, ...$this->ofContainerClass(ltrim($m[2], '\\'), $origin)];
		}

		// An override of an abstract method inherits the tag with a return type of its own.
		if (
			$inCatalog
			|| (
				$method !== null
				&& !self::isAbstract($method)
				&& ComponentClassName::of($method->getVariants()[0]->getReturnType()) === null
			)
		) {
			$violations[] = new TagViolation(
				'orisai.nette.forms.missingControlClass',
				$origin . ' names no container class'
					. ($inCatalog ? '' : ', and the method declares no return type naming one') . '.',
			);
		}

		return $violations;
	}

	/**
	 * @return list<TagViolation>
	 */
	private function ofContainerClass(string $class, string $origin): array
	{
		$reflectionProvider = $this->reader->getReflectionProvider();
		if (!$reflectionProvider->hasClass($class)) {
			return [
				new TagViolation(
					'orisai.nette.forms.unknownControlClass',
					sprintf(
						'%s names class %s, which does not exist; write it as a fully qualified name.',
						$origin,
						$class,
					),
				),
			];
		}

		return $reflectionProvider->getClass($class)->is(Container::class)
			? []
			: [
				new TagViolation(
					'orisai.nette.forms.invalidControlClass',
					sprintf('%s names class %s, which is no %s.', $origin, $class, Container::class),
				),
			];
	}

	/**
	 * @return list<TagViolation>
	 */
	private function ofRuleCast(string $operands, string $origin): array
	{
		$parts = preg_split('~\s+~', $operands);
		if ($parts === false || count($parts) < 3) {
			return [self::malformed(self::RuleCast, $origin, 'it names no rule, read type and write spec')];
		}

		return [
			...$this->ofType(self::RuleCast, $parts[1], $origin),
			...$this->ofWriteSpec(self::RuleCast, $parts[2], $origin),
		];
	}

	/**
	 * @return list<TagViolation>
	 */
	private function ofWriteSpec(string $tag, string $spec, string $origin): array
	{
		if (!ControlAcceptedTypeResolver::isSpec($spec)) {
			return [self::malformed($tag, $origin, self::named($spec) . ' is no write spec')];
		}

		$colon = strpos($spec, ':');

		return $colon === false ? [] : $this->ofType($tag, substr($spec, $colon + 1), $origin);
	}

	/**
	 * @return list<TagViolation>
	 */
	private function ofType(string $tag, string $written, string $origin): array
	{
		$type = $this->reader->typeOrNull($written);
		if ($type === null) {
			return [self::malformed($tag, $origin, self::named($written) . ' is no type')];
		}

		foreach ($type->getReferencedClasses() as $class) {
			if (!$this->reader->getReflectionProvider()->hasClass($class)) {
				return [
					new TagViolation(
						'orisai.nette.forms.malformed',
						sprintf(
							'A type of %s names class %s, which does not exist; write it as a fully qualified name.',
							$origin,
							$class,
						),
					),
				];
			}
		}

		return [];
	}

	private static function isAbstract(ExtendedMethodReflection $method): bool
	{
		$abstract = $method->isAbstract();

		return $method->getDeclaringClass()->isInterface() || (is_bool($abstract) ? $abstract : $abstract->yes());
	}

	private static function named(string $operand): string
	{
		return $operand === '' ? 'an empty operand' : $operand;
	}

	private static function malformed(string $tag, string $origin, string $reason): TagViolation
	{
		return new TagViolation(
			'orisai.nette.forms.malformed',
			sprintf('Malformed %s: %s; the grammar is %s %s.', $origin, $reason, $tag, self::Grammar[$tag] ?? ''),
		);
	}

}
