<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use Nette\Forms\Container;
use Nette\Forms\Controls\BaseControl;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\Forms\ComponentNameSyntax;
use OriPhpstan\Nette\Latte\Forms\ControlReference;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use OriPhpstan\Nette\Latte\TemplatePath;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\VerbosityLevel;
use function array_keys;
use function count;
use function in_array;
use function ltrim;
use function sprintf;

// A component handed to a form macro as a value ({input $row['name']}, {formContainer $row}, {label $item}): every
// generation of the forms bridge takes an object as the component itself (Latte 2 `is_object($ʟ_tmp = …) ? $ʟ_tmp :`,
// Runtime::item() and the 3.3 runtime's get() alike), so whether the macro fits it is a question of the value's type,
// which the forms extension types (a replicator row from getContainers() is its row shape). Asked of the same
// MacroSuitability as a named reference; the macro is the one lexical reference with a whole value on the line.

/**
 * @implements Rule<StaticCall>
 */
final class FormMacroValueRule implements Rule
{

	private const CONTAINER_METHOD = 'formContainer';

	private const CONTROL_METHODS = ['formField', 'formFieldPart', 'formLabel', 'formInput'];

	private FormMacroCollector $collector;

	private MacroSuitability $suitability;

	private LatteUniverse $universe;

	private bool $enabled;

	public function __construct(
		ConfigurationGuard $guard,
		FormMacroCollector $collector,
		MacroSuitability $suitability,
		LatteUniverse $universe
	)
	{
		$this->collector = $collector;
		$this->suitability = $suitability;
		$this->universe = $universe;
		$this->enabled = $guard->isBridgeEnabled() && $guard->isLatteDiscoveryEnabled();
	}

	public function getNodeType(): string
	{
		return StaticCall::class;
	}

	/**
	 * @param StaticCall $node
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		if (
			!$this->enabled
			|| !$node->class instanceof Name
			|| ltrim($node->class->toString(), '\\') !== Helpers::class
			|| !$node->name instanceof Identifier
			|| !TemplatePath::is($scope->getFile())
		) {
			return [];
		}

		$method = $node->name->toString();
		$isContainerMacro = $method === self::CONTAINER_METHOD;
		if (!$isContainerMacro && !in_array($method, self::CONTROL_METHODS, true)) {
			return [];
		}

		$arg = $node->getArgs()[0] ?? null;
		if (!$arg instanceof Arg) {
			return [];
		}

		$type = $scope->getType($arg->value);
		if (!$type->isObject()->yes()) {
			return [];
		}

		$line = $node->getStartLine();
		$kind = $this->kindAt($this->universe->relativePath($scope->getFile()), $line, $isContainerMacro);
		if ($kind === null) {
			return [];
		}

		if ((new ObjectType(Container::class))->isSuperTypeOf($type)->yes()) {
			$identity = new ComponentIdentity(ComponentIdentity::KIND_CONTAINER, $type->getObjectClassNames());
		} elseif ((new ObjectType(BaseControl::class))->isSuperTypeOf($type)->yes()) {
			$identity = new ComponentIdentity(ComponentIdentity::KIND_CONTROL, $type->getObjectClassNames());
		} else {
			return [];
		}

		$mismatch = $this->suitability->mismatch($kind, $identity);
		if ($mismatch === null) {
			return [];
		}

		$described = $type->describe(VerbosityLevel::typeOnly());
		if ($mismatch === MacroSuitability::MISMATCH_CONTAINER_AS_CONTROL) {
			$message = sprintf('Component %s given to a form macro is a container, not a control.', $described);
			$identifier = LatteFormsRule::CONTAINER_AS_CONTROL_IDENTIFIER;
		} elseif ($mismatch === MacroSuitability::MISMATCH_CONTROL_AS_CONTAINER) {
			$message = sprintf('Component %s given to a form macro is a control, not a container.', $described);
			$identifier = LatteFormsRule::CONTROL_AS_CONTAINER_IDENTIFIER;
		} else {
			$message = sprintf('Control %s given to a form macro renders no label.', $described);
			$identifier = LatteFormsRule::LABELLESS_CONTROL_IDENTIFIER;
		}

		return [
			RuleErrorBuilder::message($message)
				->identifier($identifier)
				->line($line)
				->build(),
		];
	}

	// The macro of the line's whole-value references: a line with references of several macros, or with none the scan
	// recorded, says nothing about which macro this call compiles. Neither does one after a whole-value {label}: Latte 2
	// compiles a label with the line of the next macro.

	/**
	 * @return ControlReference::KIND_*|null
	 */
	private function kindAt(string $relPath, int $line, bool $isContainerMacro): ?string
	{
		$kinds = [];
		foreach ($this->collector->sitesFor($relPath) as $site) {
			foreach ($site->getReferences() as $reference) {
				if ($reference->getName() !== ComponentNameSyntax::DYNAMIC_SEGMENT) {
					continue;
				}

				if ($reference->getLine() === $line) {
					$kinds[$reference->getKind()] = true;
				} elseif (
					$reference->getLine() === $line - 1
					&& $reference->getKind() === ControlReference::KIND_LABEL
				) {
					return null;
				}
			}
		}

		if (count($kinds) !== 1) {
			return null;
		}

		$kind = array_keys($kinds)[0];

		return ($kind === ControlReference::KIND_CONTAINER) === $isContainerMacro ? $kind : null;
	}

}
