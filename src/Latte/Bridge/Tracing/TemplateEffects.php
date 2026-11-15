<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Tracing;

use Nette\Application\UI\TemplateFactory as UiTemplateFactory;
use OriPhpstan\Nette\Forms\Shape\Certainty;
use OriPhpstan\Nette\Latte\Bridge\CallableFact;
use OriPhpstan\Nette\Tracing\Compose\Frame;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use function in_array;
use function is_string;
use function preg_match;
use function spl_object_id;
use function strtolower;

// The effects of one statement on the template objects of the Latte domain, for the class a body is composed for.
// A template object is named by where it comes from: the renderer's own template, the one createTemplate() builds
// (inside an override), one a local holds, or one created in place.
/**
 * @phpstan-type Effect array{kind: 'init', identity: string, fromCreate: bool}|array{kind: 'callable', identity: string, type: TemplateRegistry::FILTER|TemplateRegistry::FUNCTION, name: string, fact: CallableFact}|array{kind: 'open', identity: string, type: TemplateRegistry::FILTER|TemplateRegistry::FUNCTION, reason: CallableFact::OPEN_*}|array{kind: 'setFile', identity: string, path: string|null}|array{kind: 'render', identity: string, hasFile: bool, path: string|null}
 */
final class TemplateEffects
{

	private const CALLABLE_NAME_PATTERN = '~^[a-z_][a-z0-9_]*$~i';

	private const RENDER_METHODS = ['render', 'rendertostring'];

	private TemplateRecognizer $recognizer;

	/** @var array<string, array{templates: array<string, string>, engines: array<string, string>}> */
	private array $origins = [];

	public function __construct(TemplateRecognizer $recognizer)
	{
		$this->recognizer = $recognizer;
	}

	/**
	 * @param ClassMethod|Closure|ArrowFunction $node
	 * @param list<string> $readSet
	 * @return list<Effect>
	 */
	public function of(Stmt $stmt, Frame $frame, $node, array &$readSet): array
	{
		$origins = $this->originsOf($frame, $node);

		if ($stmt instanceof Expression) {
			$expr = $stmt->expr instanceof Assign ? $stmt->expr->expr : $stmt->expr;
		} elseif ($stmt instanceof Return_) {
			$expr = $stmt->expr;
		} else {
			return [];
		}

		if ($expr === null) {
			return [];
		}

		$render = $this->render($expr, $frame, $origins);
		if ($render !== null) {
			return [$render];
		}

		if ($stmt instanceof Expression && $stmt->expr instanceof Assign) {
			$init = $this->init($stmt->expr, $frame);

			return $init === null ? [] : [$init];
		}

		if (!$stmt instanceof Expression || !$stmt->expr instanceof MethodCall) {
			return [];
		}

		$call = $stmt->expr;
		if (!$call->name instanceof Identifier) {
			return [];
		}

		$method = strtolower($call->name->toString());
		$receiver = $this->receiver($call->var, $frame, $origins);
		if ($receiver === null) {
			return [];
		}

		[$identity, $engine] = $receiver;

		if ($method === 'setfile' && !$engine) {
			$argument = $this->recognizer->firstArgValue($call->args);

			return [[
				'kind' => 'setFile',
				'identity' => $identity,
				'path' => $argument === null ? null : $this->recognizer->resolveLiteralPath(
					$argument,
					$frame->getFile(),
				),
			]];
		}

		if ($method !== 'addfilter' && $method !== 'addfilterloader' && $method !== 'addfunction') {
			return [];
		}

		$type = $method === 'addfunction' ? TemplateRegistry::FUNCTION : TemplateRegistry::FILTER;
		$nameExpr = TemplateRecognizer::argValue($call->args, 0, 'name');
		if ($method === 'addfilterloader' || !$nameExpr instanceof String_) {
			return [[
				'kind' => 'open',
				'identity' => $identity,
				'type' => $type,
				'reason' => $method === 'addfilterloader' ? CallableFact::OPEN_LOADER : CallableFact::OPEN_DYNAMIC_NAME,
			]];
		}

		if (preg_match(self::CALLABLE_NAME_PATTERN, $nameExpr->value) !== 1) {
			return [];
		}

		[$kind, $target, $contentAware] = $this->recognizer->classifyFilterCallable(
			TemplateRecognizer::argValue($call->args, 1, 'callback'),
			$frame->getEntryClass(),
			$frame->getLexicalClass(),
			$readSet,
		);

		return [[
			'kind' => 'callable',
			'identity' => $identity,
			'type' => $type,
			'name' => $nameExpr->value,
			'fact' => new CallableFact(
				$nameExpr->value,
				$kind,
				$target,
				$contentAware && $type === TemplateRegistry::FILTER,
				Certainty::HAPPENS,
				[['file' => $frame->getFile(), 'line' => $call->getStartLine()]],
			),
		]];
	}

	/**
	 * @param array{templates: array<string, string>, engines: array<string, string>} $origins
	 * @return array{kind: 'render', identity: string, hasFile: bool, path: string|null}|null
	 */
	private function render(Expr $expr, Frame $frame, array $origins): ?array
	{
		if (
			!$expr instanceof MethodCall
			|| !$expr->name instanceof Identifier
			|| !in_array(strtolower($expr->name->toString()), self::RENDER_METHODS, true)
		) {
			return null;
		}

		$receiver = $this->receiver($expr->var, $frame, $origins);
		if ($receiver === null || $receiver[1]) {
			return null;
		}

		$argument = TemplateRecognizer::argValue($expr->args, 0, 'file');
		if ($argument instanceof ConstFetch && strtolower($argument->name->toString()) === 'null') {
			$argument = null;
		}

		return [
			'kind' => 'render',
			'identity' => $receiver[0],
			'hasFile' => $argument !== null,
			'path' => $argument === null ? null : $this->recognizer->resolveLiteralPath($argument, $frame->getFile()),
		];
	}

	/**
	 * @return array{kind: 'init', identity: string, fromCreate: bool}|null
	 */
	private function init(Assign $assign, Frame $frame): ?array
	{
		if (
			!$assign->var instanceof Variable
			|| !is_string($assign->var->name)
			|| !$this->recognizer->isTrustedCreateTemplateCall(
				$assign->expr,
				$frame->getEntryClass(),
				$frame->getLexicalClass(),
			)
			|| self::isCreateTemplateFrame($frame)
		) {
			return null;
		}

		$call = $assign->expr;
		$fromCreate = true;
		if ($call instanceof MethodCall) {
			$receiver = $this->recognizer->classOfReceiverExpr(
				$call->var,
				$frame->getEntryClass(),
				$frame->getLexicalClass(),
			);
			$fromCreate = $receiver === null || !$receiver->is(UiTemplateFactory::class);
		} elseif ($call instanceof StaticCall) {
			$receiver = $this->recognizer->staticCallReceiverClass(
				$call,
				$frame->getEntryClass(),
				$frame->getLexicalClass(),
			);
			$fromCreate = $receiver === null || !$receiver->is(UiTemplateFactory::class);
		}

		return ['kind' => 'init', 'identity' => self::local($frame, $assign->var->name), 'fromCreate' => $fromCreate];
	}

	/**
	 * @param array{templates: array<string, string>, engines: array<string, string>} $origins
	 * @return array{string, bool}|null the template object and whether the expression is its engine
	 */
	private function receiver(Expr $expr, Frame $frame, array $origins): ?array
	{
		if ($expr instanceof Variable && is_string($expr->name)) {
			if (isset($origins['templates'][$expr->name])) {
				return [$origins['templates'][$expr->name], false];
			}

			return isset($origins['engines'][$expr->name]) ? [$origins['engines'][$expr->name], true] : null;
		}

		if (
			$expr instanceof MethodCall
			&& $expr->name instanceof Identifier
			&& strtolower($expr->name->toString()) === 'getlatte'
		) {
			$template = $this->receiver($expr->var, $frame, $origins);

			return $template === null || $template[1] ? null : [$template[0], true];
		}

		$identity = $this->originIdentity($expr, $frame);

		return $identity === null ? null : [$identity, false];
	}

	// A template origin's object: the renderer's own template, the one being created, or a fresh one; a template
	// of another object is not traced.
	private function originIdentity(Expr $expr, Frame $frame): ?string
	{
		$entry = $frame->getEntryClass();
		$lexical = $frame->getLexicalClass();
		if (!$this->recognizer->isTemplateOrigin($expr, $entry, $lexical)) {
			return null;
		}

		if ($this->recognizer->isTrustedCreateTemplateCall($expr, $entry, $lexical)) {
			return self::isCreateTemplateFrame($frame) ? TemplateTraceState::CREATED : 'fresh:' . spl_object_id($expr);
		}

		if ($expr instanceof PropertyFetch) {
			return TemplateTraceState::OWN;
		}

		return ($expr instanceof MethodCall && $expr->var instanceof Variable && $expr->var->name === 'this')
			|| $expr instanceof StaticCall
			? TemplateTraceState::OWN
			: null;
	}

	/**
	 * @param ClassMethod|Closure|ArrowFunction $node
	 * @return array{templates: array<string, string>, engines: array<string, string>}
	 */
	private function originsOf(Frame $frame, $node): array
	{
		$key = $frame->getKey() . "\0" . $frame->getEntryClass()->getName();
		if (isset($this->origins[$key])) {
			return $this->origins[$key];
		}

		$stmts = $node instanceof ArrowFunction ? [$node->expr] : ($node->stmts ?? []);
		$templates = [];
		$engines = [];
		$assigns = (new NodeFinder())->find(
			$stmts,
			static fn (Node $candidate): bool => $candidate instanceof Assign
				&& $candidate->var instanceof Variable
				&& is_string($candidate->var->name),
		);
		foreach ($assigns as $assign) {
			if (!$assign instanceof Assign || !$assign->var instanceof Variable || !is_string($assign->var->name)) {
				continue;
			}

			$name = $assign->var->name;
			if ($this->recognizer->isTrustedCreateTemplateCall(
				$assign->expr,
				$frame->getEntryClass(),
				$frame->getLexicalClass(),
			)) {
				$templates[$name] = self::isCreateTemplateFrame($frame)
					? TemplateTraceState::CREATED
					: self::local($frame, $name);

				continue;
			}

			$identity = $this->originIdentity($assign->expr, $frame);
			if ($identity !== null) {
				$templates[$name] = $identity;
			}
		}

		foreach ($assigns as $assign) {
			if (!$assign instanceof Assign || !$assign->var instanceof Variable || !is_string($assign->var->name)) {
				continue;
			}

			$value = $assign->expr;
			if (
				$value instanceof MethodCall
				&& $value->name instanceof Identifier
				&& strtolower($value->name->toString()) === 'getlatte'
			) {
				$template = $this->receiver($value->var, $frame, ['templates' => $templates, 'engines' => []]);
				if ($template !== null && !$template[1]) {
					$engines[$assign->var->name] = $template[0];
				}
			}
		}

		return $this->origins[$key] = ['templates' => $templates, 'engines' => $engines];
	}

	private static function isCreateTemplateFrame(Frame $frame): bool
	{
		return strtolower($frame->getMethodName()) === 'createtemplate';
	}

	private static function local(Frame $frame, string $name): string
	{
		return 'local:' . $frame->getKey() . ':' . $name;
	}

}
