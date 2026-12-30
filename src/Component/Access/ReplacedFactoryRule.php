<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Tree\ComponentChildren;
use OriPhpstan\Nette\Component\Tree\ComponentContent;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\MethodReturnStatementsNode;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use function implode;
use function strlen;
use function strncmp;
use function strrpos;
use function substr;

/**
 * A replaced factory whose component lacks one the parent class's holds for certain, or holds one of a class the code
 * of the parent class does not expect.
 *
 * @implements Rule<MethodReturnStatementsNode>
 */
final class ReplacedFactoryRule implements Rule
{

	private bool $enabled;

	private ReplacedFactories $factories;

	private ComponentScopes $scopes;

	private ScopeUses $uses;

	private ComponentChildren $children;

	private ReflectionProvider $reflectionProvider;

	public function __construct(
		ConfigurationGuard $guard,
		bool $enabled,
		ReplacedFactories $factories,
		ComponentScopes $scopes,
		ScopeUses $uses,
		ComponentChildren $children,
		ReflectionProvider $reflectionProvider
	)
	{
		$guard->validate();
		$this->enabled = $enabled;
		$this->factories = $factories;
		$this->scopes = $scopes;
		$this->uses = $uses;
		$this->children = $children;
		$this->reflectionProvider = $reflectionProvider;
	}

	public function getNodeType(): string
	{
		return MethodReturnStatementsNode::class;
	}

	/**
	 * @param MethodReturnStatementsNode $node
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		$factory = $this->enabled ? $this->factories->of($node) : null;
		if ($factory === null) {
			return [];
		}

		$expected = $this->children->exactChildOf($factory->getDefiner()->getName(), $factory->getName());
		$given = $this->children->exactChildOf($factory->getClass()->getName(), $factory->getName());
		if ($expected === null || $given === null) {
			return [];
		}

		$expected->track($scope);
		$given->track($scope);

		$errors = $this->compare($factory, $expected->getContents(), $given->getContents());
		$this->uses->emit($scope);

		return $errors;
	}

	/**
	 * @param list<ComponentContent> $expected
	 * @param list<ComponentContent> $given
	 * @return list<IdentifierRuleError>
	 */
	private function compare(ReplacedFactory $factory, array $expected, array $given): array
	{
		$byPath = [];
		foreach ($given as $content) {
			$byPath[$content->getPath()] = $content;
		}

		$lacking = [];
		$errors = [];
		$settled = null;
		foreach ($expected as $content) {
			$path = $content->getPath();
			if (
				$content->getPresence() !== Certainty::HAPPENS
				|| ($settled !== null && strncmp($path, $settled . '-', strlen($settled) + 1) === 0)
			) {
				continue;
			}

			$replacing = $byPath[$path] ?? null;
			if (self::isLacking($path, $replacing, $byPath)) {
				$settled = $path;
				if (!$factory->allows(Action::REMOVE, $path)) {
					$lacking[] = $path;
				}

				continue;
			}

			$class = $replacing === null ? null : $this->unexpectedClass($content, $replacing);
			if ($class !== null || $this->hasInsideOfItsOwn($content)) {
				$settled = $path;
			}

			if ($class !== null && !$factory->allows(Action::CHANGE, $path)) {
				$errors[] = $factory->changes($path, '', $class, implode('|', $content->getClasses()));
			}
		}

		return $lacking === [] ? $errors : [$factory->lacks($lacking), ...$errors];
	}

	/**
	 * Whether the component is not there on some path for certain: where the replacement may get it from code the
	 * analysis does not follow, it is not known to be missing.
	 *
	 * @param array<string, ComponentContent> $given
	 */
	private static function isLacking(string $path, ?ComponentContent $replacing, array $given): bool
	{
		if ($replacing !== null && $replacing->getPresence() !== Certainty::MAYBE) {
			return $replacing->getPresence() === Certainty::NEVER;
		}

		$end = strrpos($path, '-');
		$holder = $end === false ? null : $given[substr($path, 0, $end)] ?? null;

		return $holder !== null && $holder->getPresence() === Certainty::HAPPENS && $holder->isClosed();
	}

	/**
	 * A class the replacement may be of that is none of the expected ones, null also where a class is not known.
	 */
	private function unexpectedClass(ComponentContent $expected, ComponentContent $given): ?string
	{
		if ($expected->getClasses() === []) {
			return null;
		}

		foreach ($given->getClasses() as $name) {
			if (!$this->isOneOf($name, $expected->getClasses())) {
				return $name;
			}
		}

		return null;
	}

	/**
	 * @param list<string> $expected
	 */
	private function isOneOf(string $name, array $expected): bool
	{
		if (!$this->reflectionProvider->hasClass($name)) {
			return true;
		}

		$class = $this->reflectionProvider->getClass($name);
		foreach ($expected as $expectedName) {
			if ($class->is($expectedName)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether what is inside the component is that component's to say: it is of a class that is a scope.
	 */
	private function hasInsideOfItsOwn(ComponentContent $content): bool
	{
		foreach ($content->getClasses() as $name) {
			if (
				$this->reflectionProvider->hasClass($name)
				&& $this->scopes->isScope($this->reflectionProvider->getClass($name))
			) {
				return true;
			}
		}

		return false;
	}

}
