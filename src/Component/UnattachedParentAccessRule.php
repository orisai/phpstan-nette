<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component;

use Nette\InvalidStateException;
use OriPhpstan\Nette\Component\Attachment\ParentAccessors;
use OriPhpstan\Nette\Component\Attachment\ThrowingAccessorCall;
use OriPhpstan\Nette\Component\Tracing\AccessorCallVisitor;
use OriPhpstan\Nette\Component\Tracing\AttachmentTracer;
use OriPhpstan\Nette\Component\Tracing\AttachmentVerdict;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Support\MagicProperties;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\FunctionLike;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\MultipleNodeTypesRule;
use PHPStan\Rules\RuleErrorBuilder;
use function assert;
use function implode;
use function sprintf;

/**
 * @implements MultipleNodeTypesRule<Expr>
 */
final class UnattachedParentAccessRule implements MultipleNodeTypesRule
{

	private const REASONS = [
		AttachmentVerdict::ATTACHED => 'it is attached on some paths reaching it',
		AttachmentVerdict::UNKNOWN => 'it is handed to or reachable by code the analysis does not read',
		AttachmentVerdict::OTHER => 'the receiver may be another component',
		AttachmentVerdict::SOME_PATHS => 'not every path reaching the call has it detached',
	];

	private AttachmentTracer $tracer;

	private bool $enabled;

	public function __construct(ConfigurationGuard $guard, AttachmentTracer $tracer, bool $enabled)
	{
		$guard->validate();
		$this->tracer = $tracer;
		$this->enabled = $enabled;
	}

	public function getNodeType(): string
	{
		return Expr::class; // @codeCoverageIgnore PHPStan dispatches a MultipleNodeTypesRule by getNodeTypes()
	}

	public function getNodeTypes(): array
	{
		return [MethodCall::class, PropertyFetch::class];
	}

	public function processNode(Node $node, Scope $scope): array
	{
		assert($node instanceof MethodCall || $node instanceof PropertyFetch);
		if (!$this->enabled || !$node->name instanceof Node\Identifier) {
			return [];
		}

		$subject = $node->name->toString() . '()';
		if ($node instanceof PropertyFetch) {
			$getter = null;
			foreach ($scope->getType($node->var)->getObjectClassReflections() as $class) {
				$getter = $class->getNativeReflection()->hasProperty($node->name->toString())
					? null
					: MagicProperties::getter($class, $node->name->toString());
				if ($getter !== null) {
					break;
				}
			}

			if ($getter === null) {
				return [];
			}

			$subject = 'Reading $' . $node->name->toString();
			$node = new MethodCall($node->var, new Node\Identifier($getter), [], $node->getAttributes());
		}

		$body = $node->getAttribute(AccessorCallVisitor::AttributeName);
		if (!$body instanceof FunctionLike || !$this->tracer->judges($body, $scope->getFile())) {
			return [];
		}

		$trace = $this->tracer->trace(
			$scope->isInClass() ? $scope->getClassReflection() : null,
			$body,
			$scope->getFile(),
			$scope,
		);
		foreach ($trace->getReadFiles() as $file) {
			if ($file !== $scope->getFile() && $this->tracer->isFirstParty($file)) {
				$scope->trackFileDependency($file);
			}
		}

		$verdict = $trace->verdictAt($node->getStartFilePos());
		if ($verdict === null || !$verdict->isPossible()) {
			return [];
		}

		assert($node->name instanceof Node\Identifier);
		$method = $node->name->toString();
		$receiverType = $scope->getType($node->var);
		if (!$receiverType->hasMethod($method)->yes()) {
			return [];
		}

		if (!ThrowingAccessorCall::throwsWhenDetached($receiverType->getMethod($method, $scope), $node, $scope)) {
			return [];
		}

		$called = $receiverType->getMethod($method, $scope);
		$accessor = ParentAccessors::throughAccessor($called->getDeclaringClass()->getName(), $called->getName());
		if ($accessor === null && $subject !== $method . '()') {
			$accessor = $method;
		}

		$noThrow = $accessor === null || $accessor === $method ? ParentAccessors::noThrowSpelling($method) : null;
		$advice = $noThrow === null
			? 'Attach the component first — $container[\'name\'] = $component — and ask afterwards.'
			: sprintf(
				'Attach the component first — $container[\'name\'] = $component — or use %s, which answers null instead of throwing.',
				$noThrow,
			);

		if ($accessor !== null) {
			$advice = sprintf('It calls %s(). %s', $accessor, $advice);
		}

		if ($verdict->isCertain()) {
			return [
				RuleErrorBuilder::message(sprintf('%s always throws %s here.', $subject, InvalidStateException::class))
					->identifier('orisai.nette.component.unattachedParentAccess')
					->tip(
						implode(
							' ',
							['The component is not attached to a parent here. ' . $advice, ...$trace->getClosedTips()],
						),
					)
					->build(),
			];
		}

		$reasons = [];
		foreach (self::REASONS as $flag => $reason) {
			if (($verdict->getReasons() & $flag) !== 0) {
				$reasons[] = $reason;
			}
		}

		return [
			RuleErrorBuilder::message(sprintf('%s may throw %s here.', $subject, InvalidStateException::class))
				->identifier('orisai.nette.component.possiblyUnattachedParentAccess')
				->tip(sprintf(
					'The component is not attached to a parent on some path reaching the call: %s. %s',
					implode('; ', $reasons),
					$advice,
				))
				->build(),
		];
	}

}
