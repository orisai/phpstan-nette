<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\Forms\ComponentNameSyntax;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use OriPhpstan\Nette\Latte\TemplatePath;
use OriPhpstan\Trace\Support\SentText;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Type\IntegerType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\UnionType;
use function in_array;
use function ltrim;

/**
 * Collects per line and name pattern of a form macro's compiled Helpers call whether the values in its name are row
 * keys: an int or a string with no constant value.
 *
 * @implements Collector<StaticCall, array{string, int, string, bool}>
 */
final class FormMacroNameCollector implements Collector
{

	private const METHODS = ['formField', 'formFieldPart', 'formContainer', 'formLabel', 'formInput'];

	private LatteUniverse $universe;

	private bool $enabled;

	public function __construct(ConfigurationGuard $guard, LatteUniverse $universe)
	{
		$this->universe = $universe;
		$this->enabled = $guard->isBridgeEnabled() && $guard->isLatteDiscoveryEnabled();
	}

	public function getNodeType(): string
	{
		return StaticCall::class;
	}

	/**
	 * @param StaticCall $node
	 * @return array{string, int, string, bool}|null
	 */
	public function processNode(Node $node, Scope $scope): ?array
	{
		if (
			!$this->enabled
			|| !$node->class instanceof Name
			|| ltrim($node->class->toString(), '\\') !== Helpers::class
			|| !$node->name instanceof Identifier
			|| !in_array($node->name->toString(), self::METHODS, true)
			|| !TemplatePath::is($scope->getFile())
		) {
			return null;
		}

		$arg = $node->getArgs()[0] ?? null;
		if (!$arg instanceof Arg || $arg->value instanceof String_ || $arg->value instanceof Int_) {
			return null;
		}

		$value = $arg->value;
		$pattern = self::patternOf($value);
		if ($pattern === null) {
			return null;
		}

		$rowKeys = true;
		foreach (self::valuesIn($value) as $inName) {
			$rowKeys = $rowKeys && self::isRowKey($scope->getType($inName));
		}

		$line = $node->getStartLine();

		return SentText::encode([
			$this->universe->relativePath($scope->getFile()),
			$line > 0 ? $line : $value->getStartLine(),
			$pattern,
			$rowKeys,
		]);
	}

	/**
	 * The name of a form macro's compiled Helpers call as of ControlReference::getName(), null for no name pattern.
	 */
	public static function patternOf(Expr $name): ?string
	{
		if ($name instanceof String_) {
			return ComponentNameSyntax::literalName($name->value);
		}

		if ($name instanceof Int_) {
			return ComponentNameSyntax::literalName((string) $name->value);
		}

		if (!$name instanceof InterpolatedString) {
			return ComponentNameSyntax::DYNAMIC_SEGMENT;
		}

		$parts = [];
		foreach ($name->parts as $part) {
			$parts[] = $part instanceof InterpolatedStringPart ? [true, $part->value] : [false, ''];
		}

		return ComponentNameSyntax::interpolatedPattern($parts);
	}

	/**
	 * @return list<Expr> the values a name with values in it is written with
	 */
	public static function valuesIn(Expr $name): array
	{
		if (!$name instanceof InterpolatedString) {
			return $name instanceof String_ || $name instanceof Int_ ? [] : [$name];
		}

		$values = [];
		foreach ($name->parts as $part) {
			if (!$part instanceof InterpolatedStringPart) {
				$values[] = $part;
			}
		}

		return $values;
	}

	private static function isRowKey(Type $type): bool
	{
		return $type->getConstantStrings() === []
			&& (new UnionType([new IntegerType(), new StringType()]))->isSuperTypeOf($type)->yes();
	}

}
