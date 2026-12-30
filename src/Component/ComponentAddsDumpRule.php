<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component;

use Nette\ComponentModel\IContainer;
use OriPhpstan\Nette\Component\Adds\ComponentAdds;
use OriPhpstan\Nette\Component\Tree\ChildExistence;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Support\SentText;
use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use function count;
use function implode;
use function json_encode;
use function sprintf;
use function strtolower;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * @implements Rule<FuncCall>
 */
final class ComponentAddsDumpRule implements Rule
{

	private const FUNCTION = 'oriphpstan\nette\component\testing\dumpcomponentadds';

	private ChildExistence $existence;

	private ReflectionProvider $reflectionProvider;

	private bool $enabled;

	public function __construct(
		ConfigurationGuard $guard,
		ChildExistence $existence,
		ReflectionProvider $reflectionProvider,
		bool $enabled
	)
	{
		$guard->validate();
		$this->existence = $existence;
		$this->reflectionProvider = $reflectionProvider;
		$this->enabled = $enabled;
	}

	public function getNodeType(): string
	{
		return FuncCall::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		if (
			!$this->enabled
			|| !$node->name instanceof Name
			|| strtolower($node->name->toString()) !== self::FUNCTION
		) {
			return [];
		}

		$args = $node->getArgs();
		$classes = isset($args[0]) ? $scope->getType($args[0]->value)->getConstantStrings() : [];
		$names = isset($args[1]) ? $scope->getType($args[1]->value)->getConstantStrings() : [];
		if (count($classes) !== 1 || count($names) !== 1) {
			return [
				RuleErrorBuilder::message(
					'dumpComponentAdds() expects a class name and a child name as constant strings.',
				)
					->nonIgnorable()
					->identifier('orisai.nette.component.addsDump')
					->build(),
			];
		}

		$class = $classes[0]->getValue();
		if (
			$this->reflectionProvider->hasClass($class)
			&& !$this->reflectionProvider->getClass($class)->is(IContainer::class)
		) {
			return [
				RuleErrorBuilder::message(sprintf(
					"What may add '%s' to %s: nothing, it is no container",
					$names[0]->getValue(),
					$class,
				))
					->nonIgnorable()
					->identifier('orisai.nette.component.addsDump')
					->build(),
			];
		}

		$this->existence->profile($class, $scope);
		$scope->emitCollectedData(
			PendingExistenceCollector::class,
			SentText::encode([
				ExistencePendingJudgement::DUMP,
				$names[0]->getValue(),
				$classes[0]->getValue(),
				$node->getStartLine(),
				[],
				null,
			]),
		);

		return [];
	}

	/**
	 * A dump finding, judged at the end of the run with the adds of every file.
	 *
	 * @return RuleErrorBuilder<IdentifierRuleError>
	 */
	public static function dump(string $className, string $name, ComponentAdds $adds): RuleErrorBuilder
	{
		$lines = [];
		foreach ($adds->allReasons($className, $name) as [$reason, $add]) {
			$lines[] = $add === null
				? $reason
				: sprintf(
					'%s: %s',
					$reason,
					(string) json_encode($add->toArray(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
				);
		}

		return RuleErrorBuilder::message(sprintf(
			"What may add '%s' to %s: %s",
			$name,
			$className,
			$lines === [] ? 'nothing' : "\n" . implode("\n", $lines),
		))
			->nonIgnorable()
			->identifier('orisai.nette.component.addsDump');
	}

}
