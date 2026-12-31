<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Dic\Inject;

use OriPhpstan\Trace\Support\SentText;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use function strtolower;

/**
 * The inject members a class declares itself, each with what the compiled containers do with it, unless the analysis
 * takes it as injected anyway; judged at the end of the run with where first-party code creates objects of the class.
 *
 * @phpstan-type Member array{0: 'm'|'p', 1: string, 2: int, 3: 'none'|'some'|'unseen', 4: list<string>}
 * @phpstan-type Declaration array{0: string, 1: list<Member>}
 *
 * @implements Collector<InClassNode, Declaration>
 */
final class InjectDeclarationCollector implements Collector
{

	private ContainerInjections $injections;

	public function __construct(ContainerInjections $injections)
	{
		$this->injections = $injections;
	}

	public function getNodeType(): string
	{
		return InClassNode::class;
	}

	/**
	 * @param InClassNode $node
	 * @return Declaration|null
	 */
	public function processNode(Node $node, Scope $scope)
	{
		if (!$this->injections->isActive()) {
			return null;
		}

		$class = $node->getClassReflection();
		if (!InjectMembers::has($class)) {
			return null;
		}

		$own = self::ownMembers($class);

		$scope->trackValueDependency(InjectionValueExtension::class, SentText::encode($class->getName()));

		$answer = $this->injections->answerFor($class->getName());
		if (
			$own === []
			|| $class->isInterface()
			|| $class->isTrait()
			|| (
				!$answer->isJudged()
				&& !$answer->isUnseen()
			)
		) {
			return null;
		}

		$members = [];
		foreach ($own as [$kind, $name, $line]) {
			$member = $kind === 'm' ? strtolower($name) : '$' . $name;
			if ($answer->isUnseen()) {
				$members[] = [$kind, $name, $line, 'unseen', []];
			} elseif (!$answer->isInjected($member)) {
				$members[] = [$kind, $name, $line, 'none', $answer->missingAt($member)];
			} elseif ($answer->missingAt($member) !== []) {
				$members[] = [$kind, $name, $line, 'some', $answer->missingAt($member)];
			}
		}

		return $members === [] ? null : SentText::encode([$class->getName(), $members]);
	}

	/**
	 * @return list<array{'m'|'p', string, int}>
	 */
	private static function ownMembers(ClassReflection $class): array
	{
		$native = $class->getNativeReflection();
		$file = $native->getFileName();
		$members = [];
		foreach ($native->getMethods() as $method) {
			if (
				$method->getDeclaringClass()->getName() === $class->getName()
				&& $method->getFileName() === $file
				&& $method->getStartLine() >= $native->getStartLine()
				&& $method->getStartLine() <= $native->getEndLine()
				&& InjectMembers::isMethod($method)
			) {
				$members[] = ['m', $method->getName(), (int) $method->getStartLine()];
			}
		}

		foreach ($native->getProperties() as $property) {
			$name = $property->getName();
			if (
				$property->getDeclaringClass()->getName() === $class->getName()
				&& $class->hasNativeProperty($name)
				&& InjectMembers::isProperty($class->getNativeProperty($name), $name)
				&& !self::fromTrait($class, $name)
			) {
				$members[] = ['p', $name, $property->getBetterReflection()->getStartLine()];
			}
		}

		return $members;
	}

	private static function fromTrait(ClassReflection $class, string $name): bool
	{
		foreach ($class->getTraits(true) as $trait) {
			if ($trait->getNativeReflection()->hasProperty($name)) {
				return true;
			}
		}

		return false;
	}

}
