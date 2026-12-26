<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Type;

use OriPhpstan\Nette\Forms\Cache\TypeCanonicalizer;
use OriPhpstan\Nette\Forms\Shape\ComponentSlot;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\ReplicatorShape;
use OriPhpstan\Nette\Forms\Shape\ShapeOrigin;
use OriPhpstan\Nette\Forms\Shape\UnknownInfo;
use OriPhpstan\Nette\Support\HandedType;
use PHPStan\Analyser\NameScope;
use PHPStan\PhpDoc\TypeNodeResolverExtension;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprStringNode;
use PHPStan\PhpDocParser\Ast\Type\ConstTypeNode;
use PHPStan\PhpDocParser\Ast\Type\GenericTypeNode;
use PHPStan\PhpDocParser\Ast\Type\IdentifierTypeNode;
use PHPStan\PhpDocParser\Ast\Type\TypeNode;
use PHPStan\Type\Type;
use function array_keys;
use function base64_decode;
use function base64_encode;
use function count;
use function is_array;
use function ltrim;
use function serialize;
use function unserialize;

/**
 * A form with its shape written as a PHPDoc type. The writing depends on the form alone: it has no places in the code
 * and each different type once.
 */
final class HandedForm implements TypeNodeResolverExtension
{

	private const FORMAT_VERSION = 3;

	/** @var array<string, FormShapeType|null> */
	private array $read = [];

	public static function write(FormShapeType $form): string
	{
		$types = [];
		$shape = self::shape($form->getFormShape(), $types);

		return HandedType::class . '<' . $form->getClassName() . ", '" . base64_encode(serialize([
			self::FORMAT_VERSION,
			$form->isValidated(),
			$form->getRenderer(),
			$form->getExpression(),
			array_keys($types),
			$shape,
		])) . "'>";
	}

	public function resolve(TypeNode $typeNode, NameScope $nameScope): ?Type
	{
		if (
			!$typeNode instanceof GenericTypeNode
			|| ltrim((string) $typeNode->type, '\\') !== HandedType::class
			|| count($typeNode->genericTypes) !== 2
			|| !$typeNode->genericTypes[0] instanceof IdentifierTypeNode
		) {
			return null;
		}

		$argument = $typeNode->genericTypes[1];
		if (!$argument instanceof ConstTypeNode || !$argument->constExpr instanceof ConstExprStringNode) {
			return null;
		}

		$class = ltrim($typeNode->genericTypes[0]->name, '\\');
		$written = $argument->constExpr->value;

		return $this->read[$class . ' ' . $written] ??= self::read($class, $written);
	}

	private static function read(string $class, string $written): ?FormShapeType
	{
		$data = @unserialize((string) base64_decode($written, true));
		if (!is_array($data) || ($data[0] ?? null) !== self::FORMAT_VERSION) {
			return null;
		}

		[, $validated, $renderer, $expression, $types, $shape] = $data;
		foreach ($types as $index => $type) {
			$types[$index] = unserialize($type);
		}

		$form = new FormShapeType($class, self::shapeOf($shape, $types), $validated);
		if ($expression !== null) {
			$form = $form->writtenAs($expression);
		}

		return $renderer === null ? $form : $form->ofRenderer($renderer);
	}

	/**
	 * @param array<string, int> $types serialized type => its index
	 * @return list<mixed>
	 */
	private static function shape(FormShape $shape, array &$types): array
	{
		$slots = [];
		foreach ($shape->getSlots() as $name => $slot) {
			$slots[$name] = [
				$slot->getName(),
				self::type($slot->getValidatedValueType(), $types),
				$slot->getPresence(),
				$slot->isNullable(),
				$slot->getAcceptedSetSpec(),
				$slot->isRequired(),
				$slot->isTypeOpaque(),
				$slot->getOmission(),
				self::type($slot->getUnvalidatedExtra(), $types),
				$slot->getControlClasses(),
				$slot->getScopedOutBy(),
				$slot->isEmptyFilled(),
			];
		}

		$containers = [];
		foreach ($shape->getContainers() as $name => $container) {
			$containers[$name] = self::shape($container, $types);
		}

		$replicators = [];
		foreach ($shape->getReplicators() as $name => $replicator) {
			$replicators[$name] = [
				self::shape($replicator->getInner(), $types),
				self::shape($replicator->getOwn(), $types),
			];
		}

		return [
			$shape->getClassName(),
			$slots,
			$containers,
			$replicators,
			$shape->getUnknown()->getReasons(),
			$shape->getUnknown()->getNameReasons(),
			$shape->getContainerPresence(),
			$shape->getReplicatorPresence(),
			$shape->getComponentTypes(),
			$shape->getComponentTypePresence(),
			$shape->getMappedTypes(),
			$shape->getOutsideNames(),
			self::type($shape->getRecordedRenderer(), $types),
			$shape->getOrigin()->toArray(),
		];
	}

	/**
	 * @param array<string, int> $types
	 */
	private static function type(?Type $type, array &$types): ?int
	{
		return $type === null ? null : $types[serialize(TypeCanonicalizer::canonicalize($type))] ??= count($types);
	}

	/**
	 * @param array<int, mixed> $written
	 * @param array<int, Type> $types
	 */
	private static function shapeOf(array $written, array $types): FormShape
	{
		$slots = [];
		foreach ($written[1] as $name => $slot) {
			$slots[$name] = (new ComponentSlot(
				$slot[0],
				$types[$slot[1]],
				$slot[2],
				[],
				null,
				$slot[3],
				$slot[4],
				$slot[5],
				$slot[6],
				$slot[7],
				$slot[8] === null ? null : $types[$slot[8]],
			))->withControlClasses($slot[9])->withScopedOutBySet($slot[10])->withEmptyFilled($slot[11]);
		}

		$containers = [];
		foreach ($written[2] as $name => $container) {
			$containers[$name] = self::shapeOf($container, $types);
		}

		$replicators = [];
		foreach ($written[3] as $name => [$inner, $own]) {
			$replicators[$name] = new ReplicatorShape(self::shapeOf($inner, $types), self::shapeOf($own, $types));
		}

		return new FormShape(
			$written[0],
			$slots,
			$containers,
			$replicators,
			new UnknownInfo($written[4], $written[5]),
			[],
			$written[6],
			$written[7],
			$written[8],
			$written[9],
			$written[10],
			$written[11],
			$written[12] === null ? null : $types[$written[12]],
			ShapeOrigin::fromArray($written[13]),
		);
	}

}
