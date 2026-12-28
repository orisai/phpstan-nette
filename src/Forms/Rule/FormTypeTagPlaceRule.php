<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Catalog\Stub\ReadTypeTag;
use PhpParser\Node;
use PhpParser\Node\Stmt\ClassConst;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\EnumCase;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\Stmt\Trait_;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\MultipleNodeTypesRule;
use PHPStan\Rules\RuleErrorBuilder;
use function sprintf;
use function strpos;

/**
 * Reports a type or choice tag written where nothing reads it, and one written more than once in a docblock.
 *
 * @implements MultipleNodeTypesRule<Node>
 */
final class FormTypeTagPlaceRule implements MultipleNodeTypesRule
{

	private bool $enabled;

	private ControlAnnotationValueTypeReader $reader;

	public function __construct(ConfigurationGuard $guard, bool $enabled, ControlAnnotationValueTypeReader $reader)
	{
		$guard->validate();
		$this->enabled = $enabled;
		$this->reader = $reader;
	}

	public function getNodeType(): string
	{
		return Node::class; // @codeCoverageIgnore PHPStan dispatches a MultipleNodeTypesRule by getNodeTypes()
	}

	public function getNodeTypes(): array
	{
		return [
			InClassNode::class,
			Trait_::class,
			ClassMethod::class,
			Property::class,
			ClassConst::class,
			EnumCase::class,
			Function_::class,
		];
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		$isClass = $node instanceof InClassNode; // @phpstan-ignore phpstanApi.instanceofAssumption
		$docComment = ($isClass ? $node->getOriginalNode() : $node)->getDocComment();
		if (
			!$this->enabled
			|| $docComment === null
			|| strpos($docComment->getText(), '@orisai-nette-form-') === false
		) {
			return [];
		}

		$errors = [];
		$catalogMethod = $this->catalogMethod($node, $scope);
		$violation = $catalogMethod === null ? null : $this->reader->typeTagViolation(
			ReadTypeTag::Name,
			$docComment->getText(),
			$catalogMethod,
		);
		if ($violation !== null) {
			$errors[] = RuleErrorBuilder::message($violation)
				->identifier('orisai.nette.forms.malformed')
				->line($node->getStartLine())
				->build();
		}

		foreach ($this->reader->typeTagCounts($docComment->getText()) as $tag => $count) {
			$reason = $isClass
				? $this->reader->typeTagMisplacement($tag, $node->getClassReflection())
				: self::misplacementOutsideClass($tag, $node, $catalogMethod !== null);
			if ($reason !== null) {
				$errors[] = RuleErrorBuilder::message(sprintf('%s has no effect: %s.', $tag, $reason))
					->identifier('orisai.nette.forms.misplacedTag')
					->line($node->getStartLine())
					->build();
			} elseif ($count > 1) {
				$errors[] = RuleErrorBuilder::message(sprintf(
					'%s is written %d times in one docblock; only the first is in effect.',
					$tag,
					$count,
				))
					->identifier('orisai.nette.forms.duplicateTag')
					->line($node->getStartLine())
					->build();
			}
		}

		return $errors;
	}

	/**
	 * @return string|null `Catalog::method()`, null for any other node
	 */
	private function catalogMethod(Node $node, Scope $scope): ?string
	{
		$class = $scope->getClassReflection();

		return $node instanceof ClassMethod && $class !== null && $this->reader->isCatalog($class)
			? $class->getName() . '::' . $node->name->toString() . '()'
			: null;
	}

	private static function misplacementOutsideClass(string $tag, Node $node, bool $inCatalog): ?string
	{
		if ($node instanceof Trait_) {
			return 'a class does not inherit it from the trait ' . $node->name;
		}

		if ($tag === ReadTypeTag::Name && $node instanceof ClassMethod) {
			return $inCatalog
				? null
				: 'it is read on a control class, an interface and a method of a catalog listed in forms.catalogs, and'
					. ' this is another method';
		}

		return 'it is read on a control class and an interface, not on a member or a function';
	}

}
