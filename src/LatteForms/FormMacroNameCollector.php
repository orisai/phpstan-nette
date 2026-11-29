<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\Forms\ComponentNameSyntax;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use OriPhpstan\Nette\Latte\TemplatePath;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Name;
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

// What the values in a form macro's name are, read off the compiled template: the eliminator leaves every
// control and container reference as a Helpers call whose argument is the name, so `{formContainer rows-{$id}}`
// is Helpers::formContainer("rows-{$id}") and `{formContainer $id}` Helpers::formContainer($id). A value is a
// row key when PHPStan proves it an int or a string with no constant value - what `$replicator[$key]` reads a
// row by in PHP. An object is a component handed in, a constant string may name an own child: neither is one.
// A call is keyed by its line and its name pattern (rows-*-name), as the lexical sites (FormMacroCollector) key
// each dynamic name; LatteFormsRule resolves the dynamic segments of a name as rows only when every call with
// that line and pattern proves its values row keys. The pattern keeps a call Latte 2 compiles with the line of
// the next macro (a {label} carries no line comment) from standing for that macro.

/**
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
		if (!$arg instanceof Arg || $arg->value instanceof String_) {
			return null;
		}

		$value = $arg->value;
		if ($value instanceof InterpolatedString) {
			$parts = [];
			$rowKeys = true;
			foreach ($value->parts as $part) {
				if ($part instanceof InterpolatedStringPart) {
					$parts[] = [true, $part->value];

					continue;
				}

				$parts[] = [false, ''];
				$rowKeys = $rowKeys && self::isRowKey($scope->getType($part));
			}

			$pattern = ComponentNameSyntax::interpolatedPattern($parts);
		} else {
			$pattern = ComponentNameSyntax::DYNAMIC_SEGMENT;
			$rowKeys = self::isRowKey($scope->getType($value));
		}

		if ($pattern === null) {
			return null;
		}

		$line = $node->getStartLine();

		return [
			$this->universe->relativePath($scope->getFile()),
			$line > 0 ? $line : $value->getStartLine(),
			$pattern,
			$rowKeys,
		];
	}

	private static function isRowKey(Type $type): bool
	{
		return $type->getConstantStrings() === []
			&& (new UnionType([new IntegerType(), new StringType()]))->isSuperTypeOf($type)->yes();
	}

}
