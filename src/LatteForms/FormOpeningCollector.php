<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use Nette\Forms\Form;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use OriPhpstan\Nette\Latte\TemplatePath;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Type\ObjectType;
use function ltrim;

/**
 * Collects per line of a form opened by its name whether the template checked the component to be a form around it.
 *
 * @implements Collector<StaticCall, array{string, int, string, bool}>
 */
final class FormOpeningCollector implements Collector
{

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
			|| $node->name->toString() !== 'form'
			|| !TemplatePath::is($scope->getFile())
		) {
			return null;
		}

		$name = $node->getArgs()[0]->value ?? null;
		if (!$name instanceof String_) {
			return null;
		}

		$line = $node->getStartLine();

		return [
			$this->universe->relativePath($scope->getFile()),
			$line > 0 ? $line : $name->getStartLine(),
			$name->value,
			self::isChecked(new String_($name->value), $scope),
		];
	}

	/** In a presenter's template `$presenter` is `$control`. */
	private static function isChecked(String_ $name, Scope $scope): bool
	{
		$control = new Variable('control');
		$presenter = new Variable('presenter');

		return self::isCheckedOn($control, $name, $scope)
			|| (
				$scope->hasVariableType('presenter')->yes()
				&& $scope->getType($presenter)->equals($scope->getType($control))
				&& self::isCheckedOn($presenter, $name, $scope)
			);
	}

	private static function isCheckedOn(Variable $receiver, String_ $name, Scope $scope): bool
	{
		$getComponent = new Identifier('getComponent');
		$reads = [
			new ArrayDimFetch($receiver, $name),
			new MethodCall($receiver, $getComponent, [new Arg($name)]),
			// The scope keys a constant by its spelling, `\false` in a compiled template.
			new MethodCall($receiver, $getComponent, [
				new Arg($name),
				new Arg(new ConstFetch(new FullyQualified('false'))),
			]),
			new MethodCall($receiver, $getComponent, [new Arg($name), new Arg(new ConstFetch(new Name('false')))]),
		];
		foreach ($reads as $read) {
			if (self::isForm($read, $scope)) {
				return true;
			}
		}

		return false;
	}

	private static function isForm(Expr $read, Scope $scope): bool
	{
		return $scope->hasExpressionType($read)->yes()
			&& (new ObjectType(Form::class))->isSuperTypeOf($scope->getType($read))->yes();
	}

}
