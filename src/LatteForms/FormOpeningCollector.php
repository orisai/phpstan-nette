<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use LogicException;
use Nette\Forms\Form;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\UnknownReason;
use OriPhpstan\Nette\Forms\Type\FormShapeType;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Postprocess\FormCheckMarker;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use OriPhpstan\Nette\Latte\TemplatePath;
use OriPhpstan\Trace\Support\SentText;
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
use PHPStan\Node\Printer\ExprPrinter;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\UnionType;
use function base64_decode;
use function base64_encode;
use function in_array;
use function ltrim;
use function serialize;
use function unserialize;

/**
 * Collects per line of an opened form what the end of the run needs of the scope: of one opened by its name whether the
 * template checked the component to be a form around it, of one given by a value the shapes the value's type carries.
 *
 * @implements Collector<StaticCall, array{string, int, string, bool, list<array{string, string|null, string}>|null}>
 */
final class FormOpeningCollector implements Collector
{

	private LatteUniverse $universe;

	private ExprPrinter $printer;

	private bool $enabled;

	public function __construct(ConfigurationGuard $guard, LatteUniverse $universe, ExprPrinter $printer)
	{
		$this->printer = $printer;
		$this->universe = $universe;
		$this->enabled = $guard->isBridgeEnabled() && $guard->isLatteDiscoveryEnabled();
	}

	public function getNodeType(): string
	{
		return StaticCall::class;
	}

	/**
	 * @param StaticCall $node
	 * @return array{string, int, string, bool, list<array{string, string|null, string}>|null}|null template, line, name or value, whether checked, and the shapes of a value, empty where not known
	 */
	public function processNode(Node $node, Scope $scope): ?array
	{
		if (
			!$this->enabled
			|| !$node->class instanceof Name
			|| ltrim($node->class->toString(), '\\') !== Helpers::class
			|| !$node->name instanceof Identifier
			|| !in_array($node->name->toString(), ['form', 'formObject'], true)
			|| !TemplatePath::is($scope->getFile())
		) {
			return null;
		}

		$name = $node->getArgs()[0]->value ?? null;
		if ($name === null) {
			return null; // @codeCoverageIgnore the eliminator gives each call the form
		}

		$line = $node->getStartLine();
		if ($node->name->toString() === 'formObject') {
			return SentText::encode([
				$this->universe->relativePath($scope->getFile()),
				$line > 0 ? $line : $name->getStartLine(),
				$this->printer->printExpr($name),
				false,
				$node->hasAttribute(Helpers::FORM_SCOPE_ATTRIBUTE) ? [] : self::shapes($scope->getType($name)),
			]);
		}

		if (!$name instanceof String_) {
			return null; // @codeCoverageIgnore as above, by its name
		}

		return SentText::encode([
			$this->universe->relativePath($scope->getFile()),
			$line > 0 ? $line : $name->getStartLine(),
			$name->value,
			self::isChecked(new String_($name->value), self::holders($node), $scope),
			null,
		]);
	}

	/**
	 * @param string $written as of shapes()
	 */
	public static function readShape(string $written): FormShape
	{
		$shape = unserialize((string) base64_decode($written, true));
		if (!$shape instanceof FormShape) {
			throw new LogicException(
				'The collected shape of a form cannot be read.',
			); // @codeCoverageIgnore written by shapes()
		}

		return $shape;
	}

	/**
	 * The renderer handing over each form the value may be, else its class, the code handing it over and its shape; a
	 * null is left out. The instance is not known, so names only code outside the building method adds open the shape.
	 *
	 * @return list<array{string, string|null, string}> empty where one has no shape
	 */
	private static function shapes(Type $type): array
	{
		$shapes = [];
		$type = TypeCombinator::removeNull($type);
		foreach ($type instanceof UnionType ? $type->getTypes() : [$type] as $form) {
			if (!$form instanceof FormShapeType || !(new ObjectType(Form::class))->isSuperTypeOf($form)->yes()) {
				return [];
			}

			$shape = $form->canonicalShape();
			if ($shape->isUnknownForm()) {
				return [];
			}

			if ($shape->getOutsideNames() !== []) {
				$shape = $shape->withUnknownReason(UnknownReason::EXTERNAL_MUTATION_UNMODELLED);
			}

			$shapes[] = [
				$form->getRenderer() ?? $form->getClassName(),
				$form->getExpression(),
				base64_encode(serialize($shape)),
			];
		}

		return $shapes;
	}

	/**
	 * @return array<string, list<string>> the variables holding the component, by the variable it is read from
	 */
	private static function holders(StaticCall $opening): array
	{
		/** @var array<string, list<string>> $holders */
		$holders = $opening->getAttribute(FormCheckMarker::HOLDERS_ATTRIBUTE) ?? [];

		return $holders;
	}

	/**
	 * In a presenter's template `$presenter` is `$control`.
	 *
	 * @param array<string, list<string>> $holders
	 */
	private static function isChecked(String_ $name, array $holders, Scope $scope): bool
	{
		$control = new Variable('control');
		$presenter = new Variable('presenter');

		return self::isCheckedOn($control, $name, $holders['control'] ?? [], $scope)
			|| (
				$scope->hasVariableType('presenter')->yes()
				&& $scope->getType($presenter)->equals($scope->getType($control))
				&& self::isCheckedOn($presenter, $name, $holders['presenter'] ?? [], $scope)
			);
	}

	/**
	 * @param list<string> $holders
	 */
	private static function isCheckedOn(Variable $receiver, String_ $name, array $holders, Scope $scope): bool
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

		foreach ($holders as $holder) {
			if (
				$scope->hasVariableType($holder)->yes()
				&& (new ObjectType(Form::class))->isSuperTypeOf($scope->getType(new Variable($holder)))->yes()
			) {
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
