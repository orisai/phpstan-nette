<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component;

use Nette\InvalidStateException;
use OriPhpstan\Nette\Component\Attachment\ParentAccessors;
use OriPhpstan\Nette\Component\Attachment\ThrowingAccessorCall;
use OriPhpstan\Nette\Component\Tracing\AccessorCallVisitor;
use OriPhpstan\Nette\Component\Tracing\AttachmentTracer;
use OriPhpstan\Nette\Component\Tracing\AttachmentVerdict;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\FunctionLike;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use function implode;
use function sprintf;

/**
 * @implements Rule<MethodCall>
 */
final class UnattachedParentAccessRule implements Rule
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
		return MethodCall::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		if (!$this->enabled || !$node->name instanceof Node\Identifier) {
			return [];
		}

		$body = $node->getAttribute(AccessorCallVisitor::AttributeName);
		if (!$body instanceof FunctionLike || !$this->tracer->judges($body, $scope->getFile())) {
			return [];
		}

		$trace = $this->tracer->trace(
			$scope->isInClass() ? $scope->getClassReflection() : null,
			$body,
			$scope->getFile(),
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
		$noThrow = $accessor === null ? ParentAccessors::noThrowSpelling($method) : null;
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
				RuleErrorBuilder::message(sprintf('%s() always throws %s here.', $method, InvalidStateException::class))
					->identifier('orisai.nette.component.unattachedParentAccess')
					->tip('The component is not attached to a parent here. ' . $advice)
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
			RuleErrorBuilder::message(sprintf('%s() may throw %s here.', $method, InvalidStateException::class))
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
