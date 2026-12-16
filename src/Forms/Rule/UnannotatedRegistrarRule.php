<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use Nette\Forms\Container as NetteContainer;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Component\AnalysedPaths;
use OriPhpstan\Nette\Forms\Graph\ContainerRegistrationDetector;
use PhpParser\Node;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;

/**
 * Reports a container method in the analysed paths registering exactly one component under one of its own parameters
 * without an `@orisai-nette-form-adds` tag, which the walk loses once the class leaves the analysed paths.
 *
 * @implements Rule<ClassMethod>
 */
final class UnannotatedRegistrarRule implements Rule
{

	private bool $enabled;

	private AnalysedPaths $analysedPaths;

	private ControlAnnotationValueTypeReader $reader;

	private ContainerRegistrationDetector $detector;

	/**
	 * @param list<string> $analysedPaths
	 */
	public function __construct(
		ConfigurationGuard $guard,
		bool $enabled,
		array $analysedPaths,
		ControlAnnotationValueTypeReader $reader
	)
	{
		$guard->validate();
		$this->enabled = $guard->isFormsEnabled() && $enabled;
		$this->analysedPaths = new AnalysedPaths($analysedPaths);
		$this->reader = $reader;
		$this->detector = new ContainerRegistrationDetector();
	}

	public function getNodeType(): string
	{
		return ClassMethod::class;
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		return $this->reader->trackDependencies($scope, fn (): array => $this->processNodeUntracked($node, $scope));
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	private function processNodeUntracked(ClassMethod $node, Scope $scope): array
	{
		if (!$this->enabled || !$this->analysedPaths->isAnalysed($scope->getFile())) {
			return [];
		}

		$classReflection = $scope->isInClass() ? $scope->getClassReflection() : null;
		// A trait declares no receiver, so the container gate cannot apply; the using class's own methods are still reported.
		if ($classReflection === null || $classReflection->isTrait()) {
			return []; // @codeCoverageIgnore PHPStan analyses a method in its class, a trait's in the class using it
		}

		if (!(new ObjectType(NetteContainer::class))->isSuperTypeOf(
			new ObjectType($classReflection->getName()),
		)->yes()) {
			return [];
		}

		$registration = ContainerRegistrationDetector::annotatableRegistration(
			$this->detector->registrations($node->stmts, ContainerRegistrationDetector::parameterIndexes($node)),
		);
		if ($registration === null) {
			return [];
		}

		$methodName = $node->name->toString();
		if (!$classReflection->hasNativeMethod($methodName)) {
			return []; // @codeCoverageIgnore PHPStan analyses only the trait methods the using class keeps
		}

		$parameter = $registration->getNameParameter();
		if ($this->alreadyDeclared($node, $classReflection->getNativeMethod($methodName), $parameter)) {
			return [];
		}

		// The declaring entity, not the class the body is analysed in: a trait body is analysed once per using class, and
		// naming the trait reports its method once, where the tag would be written.
		$trait = $scope->getTraitReflection();
		$origin = ($trait !== null ? $trait->getName() : $classReflection->getName()) . '::' . $methodName . '()';

		return [
			RuleErrorBuilder::message(
				$origin . ' registers one component under $'
					. $parameter . ' and does not declare it with '
					. ControlAnnotationValueTypeReader::ADDS_TAG_NAME . ' $' . $parameter
					. '; the registration is then visible only while this class stays inside the analysed paths.',
			)
				->identifier('orisai.nette.forms.unannotatedRegistrar')
				->line($node->getStartLine())
				->build(),
		];
	}

	/**
	 * Whether a tag already declares the adds: one written here, whatever it says (a refused one is reported by
	 * FormAddsAnnotationRule), a valid inherited one naming this parameter, or a replicator tag.
	 */
	private function alreadyDeclared(ClassMethod $node, MethodReflection $method, ?string $parameter): bool
	{
		$own = $node->getDocComment();
		if (
			$this->reader->declaresAdds($own === null ? null : $own->getText())
			|| $this->reader->declaresReplicator($method)
		) {
			return true;
		}

		foreach ($this->reader->addsSpecsForMethod($method) as $spec) {
			if ($spec->getParameterName() === $parameter) {
				return true;
			}
		}

		return false;
	}

}
