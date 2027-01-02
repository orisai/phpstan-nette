<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Postprocess\Eliminator;

use OriPhpstan\Nette\Latte\Postprocess\GlobalPropertyFetchMatcher;
use OriPhpstan\Nette\Latte\Postprocess\ImplicitBindingPruner;
use OriPhpstan\Nette\Latte\Postprocess\WrittenVariables;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Echo_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\If_;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitor\CloningVisitor;
use function array_map;
use function array_pop;
use function array_reverse;
use function assert;
use function count;
use function in_array;
use function is_array;
use function is_string;

/**
 * Reduces the control references of every generation of nette/forms' Latte bridge to the Helpers::form(),
 * formObject(), formContainer(), formField() and formLabel() calls the LatteForms bridge types.
 */
final class FormsMacroEliminator extends EliminatorVisitor
{

	/**
	 * {form x} opening a scope: pushing the form on `$this->global->formsStack` (Latte 2, nette/forms < 3.3) or
	 * handing it to the `$this->global->forms` runtime (nette/forms 3.3).
	 */
	public const ROLE_FORM_OPEN = 'formOpen';

	public const SHAPE_STACK_PUSH = 'stackPush';

	public const SHAPE_PROVIDER_BEGIN = 'providerBegin';

	/** {input x}/{label x}/{inputError x}/n:name read the control off the innermost scope. */
	public const ROLE_FIELD_LOOKUP = 'fieldLookup';

	public const SHAPE_STACK_OFFSET = 'stackOffset';

	public const SHAPE_RUNTIME_ITEM = 'runtimeItem';

	public const SHAPE_PROVIDER_GET = 'providerGet';

	/** Static FormsLatte\Runtime calls of the stack shapes. */
	public const ROLE_RUNTIME = 'runtime';

	public const ROLE_STACK_PROVIDER = 'stackProvider';

	public const ROLE_FORMS_PROVIDER = 'formsProvider';

	public const ROLE_INPUT_TEMP = 'inputTemp';

	public const ROLE_LABEL_TEMP = 'labelTemp';

	public const ROLE_ELEM_TEMP = 'elemTemp';

	private const HELPERS_CLASS = Helpers::class;

	private const CONTAINER_CLASS = 'Nette\Forms\Container';

	private const METHOD_INITIALIZE_FORM = 'initializeForm';

	private const METHOD_ITEM = 'item';

	private const METHOD_RENDER = ['renderFormBegin', 'renderFormEnd'];

	private const PROVIDER_BEGIN = 'begin';

	private const PROVIDER_END = 'end';

	private const PROVIDER_GET = 'get';

	private const PROVIDER_ELEMENT_GETTERS = ['getLabelElement' => 'getLabel', 'getControlElement' => 'getControl'];

	private const PROVIDER_SCOPE = 'getScope';

	private const PROVIDER_NESTED = 'isNested';

	private const PROVIDER_BINDS_FORM = 'bindsForm';

	private const FORM_VAR = 'form';

	private const LABEL_GETTERS = ['getLabel', 'getLabelPart'];

	private const CONTROL_GETTERS = ['getControl', 'getControlPart'];

	private const PART_GETTERS = ['getControlPart', 'getLabelPart'];

	private const LABEL_START = 'startTag';

	private const LABEL_END = 'endTag';

	private const LABEL_ATTRIBUTES = 'addAttributes';

	private const CONTAINER_VAR = 'formContainer';

	private const DYNAMIC_TEMP = "\u{29F}_tmp";

	private const DYNAMIC_FIELD_ATTRIBUTE = 'formsMacroEliminator.dynamicField';

	private const TEMP_ATTRIBUTE = 'formsMacroEliminator.temp';

	private const TEMP_RENAMES = [
		self::ROLE_INPUT_TEMP => 'latteInput',
		self::ROLE_LABEL_TEMP => 'latteLabel',
		self::ROLE_ELEM_TEMP => 'latteElem',
	];

	private bool $labelBound = false;

	private bool $dynamicInputBound = false;

	private ?Expr $inputBinding = null;

	/** @var list<array{bool, Expr|null}> */
	private array $providerScopes = [];

	private FormScopes $scopes;

	public function describePattern(): string
	{
		return '{form x}/{form $var}/{formContext x}/<form n:name> $form = formsStack[] = uiControl["x"] '
			. '(or is_object(...) ? ... : uiControl[...] for an object form) | $this->global->forms->begin($form = ..., '
			. 'global: ...) -> $form = Helpers::form(\'x\') / Helpers::formObject($var); initializeForm($form), '
			. 'echo renderFormBegin(...)/renderFormEnd(...), array_pop(formsStack), $this->global->forms->end() and the '
			. '{/formContainer} re-derive ($formContainer = end(formsStack) | forms->getScope()) dropped (unprovable '
			. 'parent restore); {/form} $form = forms->end() ?? $form -> $form = <the enclosing {form} of the method> '
			. 'or dropped; {formContainer c} formsStack[] = $formContainer = <lookup> | forms->begin($formContainer '
			. '= forms->get(\'c\', Container::class)) -> $formContainer = Helpers::formContainer(\'c\'); '
			. '{input}/{label}/{inputError}/n:name end(formsStack)["x"] | Runtime::item(\'x\', $this->global) | '
			. 'forms->get(\'x\') | forms->getLabelElement(\'x\')/getControlElement(\'x\') (-> formField(\'x\')->getLabel()'
			. '/getControl()) | is_object($ʟ_tmp = $x) ? $ʟ_tmp : end(formsStack)[$ʟ_tmp] -> Helpers::formField(\'x\') '
			. '/ Helpers::formField($x) with the trailing ->getControl()/->getLabel()/->getError()/'
			. '->getControlPart()->attributes() chain kept; $ʟ_input/$ʟ_label/$ʟ_elem temps renamed to '
			. '$latteInput/$latteLabel/$latteElem: ' . $this->patterns()->describe();
	}

	/**
	 * @param array<Node> $nodes
	 * @return null
	 */
	public function beforeTraverse(array $nodes)
	{
		$this->providerScopes = [];
		$this->scopes = new FormScopes();

		return null;
	}

	/**
	 * @return null
	 */
	public function enterNode(Node $node)
	{
		if ($node instanceof ClassMethod) {
			$this->providerScopes = [];
			$this->scopes = new FormScopes();
		} elseif ($node instanceof Foreach_) {
			$this->noteWrites($node->valueVar);
			if ($node->keyVar !== null) {
				$this->noteWrites($node->keyVar);
			}
		} elseif ($node instanceof Assign || $node instanceof AssignRef || $node instanceof AssignOp) {
			$this->noteWrites($node->var);
		}

		return null;
	}

	/**
	 * @return array<Stmt>|Node|int|null
	 */
	public function leaveNode(Node $node)
	{
		if ($node instanceof Expression) {
			$this->noteInputBinding($node->expr);
			$rebuilt = $this->rebuildFormOpen($node->expr) ?? $this->rebuildContainerPush($node->expr);
			$this->noteProviderScopeOpen($node->expr, $rebuilt);
			$this->noteScopeOpen($node->expr, $rebuilt);
			if ($rebuilt !== null) {
				$rebuilt->setAttribute(ImplicitBindingPruner::ATTRIBUTE, ImplicitBindingPruner::KIND_VALUE);

				return new Expression($rebuilt, $node->getAttributes());
			}

			if ($this->isFormRestore($node->expr)) {
				array_pop($this->providerScopes);

				return $this->restoreEnclosingForm($node);
			}

			if ($node->expr instanceof MethodCall && $this->isProviderCall($node->expr, self::PROVIDER_END)) {
				array_pop($this->providerScopes);
			}

			return $this->isScopePlumbing($node->expr) ? NodeVisitor::REMOVE_NODE : null;
		}

		if ($node instanceof If_) {
			return $this->rebuildLabelIf($node);
		}

		if ($node instanceof Echo_) {
			if (count($node->exprs) !== 1) {
				return null;
			}

			return $this->isRenderCall($node->exprs[0]) ? NodeVisitor::REMOVE_NODE : $this->rebuildLabelEcho($node);
		}

		if ($node instanceof Variable && is_string($node->name)) {
			foreach (self::TEMP_RENAMES as $role => $rename) {
				if ($this->patterns()->hasName($role, $node->name)) {
					return new Variable($rename, [self::TEMP_ATTRIBUTE => true] + $node->getAttributes());
				}
			}

			return null;
		}

		if (!$node instanceof Expr) {
			return null;
		}

		if ($node instanceof Assign && $node->var->getAttribute(self::TEMP_ATTRIBUTE) === true) {
			$node->setAttribute(ImplicitBindingPruner::ATTRIBUTE, ImplicitBindingPruner::KIND_VALUE);
		}

		if ($node instanceof FuncCall || $node instanceof MethodCall) {
			$this->noteScopeClose($node);
		}

		$element = $this->rebuildProviderElement($node);
		if ($element !== null) {
			return $element;
		}

		$input = $this->rebuildAttributedInput($node) ?? $this->rebuildPartGetter($node) ?? $this->rebuildControlHtml(
			$node,
		);
		if ($input !== null) {
			return $input;
		}

		$dynamic = $this->matchDynamicFieldReference($node);
		if ($dynamic !== null) {
			$call = $this->helperCall('formField', $dynamic, $node);
			$call->setAttribute(self::DYNAMIC_FIELD_ATTRIBUTE, true);

			return $call;
		}

		$lookup = $this->matchFieldLookup($node);
		if ($lookup !== null) {
			return $this->isVariableNamed($lookup, self::DYNAMIC_TEMP)
				? null
				: $this->helperCall('formField', $lookup, $node);
		}

		$container = $this->matchContainerLookup($node);
		if ($container === null || $this->isVariableNamed($container, self::DYNAMIC_TEMP)) {
			return null;
		}

		return $this->helperCall('formContainer', $container, $node);
	}

	/**
	 * Records a scope nette/forms 3.3.1 opens by begin(): {formContainer} passes `bindsForm: false`, every form open
	 * binds $form, which {/form} restores to the nearest enclosing binding scope.
	 */
	private function noteProviderScopeOpen(Expr $expr, ?Assign $rebuilt): void
	{
		if (
			!$this->patterns()->hasName(self::ROLE_FORM_OPEN, self::SHAPE_PROVIDER_BEGIN)
			|| !$expr instanceof MethodCall
			|| !$this->isProviderCall($expr, self::PROVIDER_BEGIN)
		) {
			return;
		}

		$bindsForm = true;
		foreach ($expr->args as $arg) {
			if (
				$arg instanceof Arg
				&& $arg->name !== null
				&& $arg->name->toString() === self::PROVIDER_BINDS_FORM
			) {
				$bindsForm = !($arg->value instanceof ConstFetch && $arg->value->name->toLowerString() === 'false');
			}
		}

		$this->providerScopes[] = [$bindsForm, $bindsForm && $rebuilt !== null ? $rebuilt->expr : null];
	}

	private function noteWrites(Expr $target): void
	{
		if (in_array(self::FORM_VAR, WrittenVariables::of($target), true)) {
			$this->scopes->writeForm();
		}
	}

	private function noteScopeOpen(Expr $expr, ?Assign $rebuilt): void
	{
		if ($rebuilt !== null && $rebuilt->expr instanceof StaticCall) {
			$name = $this->matchHelperCall($rebuilt->expr, 'formContainer');
			if ($name !== null) {
				$this->scopes->openContainer($name);
			} else {
				$this->scopes->openForm(
					$rebuilt->expr->hasAttribute(Helpers::FORM_SCOPE_ATTRIBUTE)
						? null
						: $this->matchHelperCall($rebuilt->expr, 'form'),
				);
			}

			return;
		}

		$target = $expr instanceof Assign && $expr->expr instanceof Assign ? $expr->expr : $expr;
		if (
			($expr instanceof Assign && $this->isFormsStackPush($expr->var))
			|| ($target instanceof Assign && $this->isFormsStackPush($target->var))
			|| ($expr instanceof MethodCall && $this->isProviderCall($expr, self::PROVIDER_BEGIN))
		) {
			$this->scopes->openUnknown();
		}
	}

	private function noteScopeClose(Expr $expr): void
	{
		if (
			($expr instanceof FuncCall && $this->isFormsStackCall($expr, 'array_pop'))
			|| ($expr instanceof MethodCall && $this->isProviderCall($expr, self::PROVIDER_END))
		) {
			$this->scopes->close();
		}
	}

	/** Matches `$form = $this->global->forms->end() ?? $form;`. */
	private function isFormRestore(Expr $expr): bool
	{
		return $expr instanceof Assign
			&& $this->isVariableNamed($expr->var, self::FORM_VAR)
			&& $expr->expr instanceof Coalesce
			&& $expr->expr->left instanceof MethodCall
			&& $this->isProviderCall($expr->expr->left, self::PROVIDER_END)
			&& $expr->expr->left->args === []
			&& $this->isVariableNamed($expr->expr->right, self::FORM_VAR);
	}

	/**
	 * @return Expression|int
	 */
	private function restoreEnclosingForm(Expression $node)
	{
		foreach (array_reverse($this->providerScopes) as [$bindsForm, $source]) {
			if (!$bindsForm) {
				continue;
			}

			if ($source === null) {
				break;
			}

			$copy = (new NodeTraverser(new CloningVisitor()))->traverse([$source])[0];
			assert($copy instanceof Expr);
			if ($node->hasAttribute('startLine')) {
				$copy->setAttribute('startLine', $node->getStartLine());
				$copy->setAttribute('endLine', $node->getEndLine());
			}

			$restore = new Assign(new Variable(self::FORM_VAR), $copy);
			$restore->setAttribute(ImplicitBindingPruner::ATTRIBUTE, ImplicitBindingPruner::KIND_STATEMENT);

			return new Expression($restore, $node->getAttributes());
		}

		return NodeVisitor::REMOVE_NODE;
	}

	private function rebuildFormOpen(Expr $expr): ?Assign
	{
		$open = $this->matchStackFormOpen($expr) ?? $this->matchProviderFormOpen($expr);
		if ($open === null) {
			return null;
		}

		[$formVar, $source] = $open;

		if ($this->matchHelperCall($source, 'formContainer') !== null) {
			return new Assign($formVar, $source);
		}

		if (
			$source instanceof ArrayDimFetch
			&& $source->dim !== null
			&& GlobalPropertyFetchMatcher::matches($source->var, 'uiControl')
		) {
			return new Assign($formVar, $this->helperCall('form', $source->dim, $source));
		}

		$dynamicSource = $this->matchDynamicFormSource($source);
		if ($dynamicSource === null) {
			return null;
		}

		[$method, $name] = $dynamicSource;

		$call = $this->helperCall($method, $name, $source);
		if ($source instanceof Ternary && $source->else instanceof Ternary) {
			$call->setAttribute(Helpers::FORM_SCOPE_ATTRIBUTE, true);
		}

		return new Assign($formVar, $call);
	}

	/**
	 * @return array{Variable, Expr}|null
	 */
	private function matchStackFormOpen(Expr $expr): ?array
	{
		if (!$this->patterns()->hasName(self::ROLE_FORM_OPEN, self::SHAPE_STACK_PUSH)) {
			return null;
		}

		if (!$expr instanceof Assign || !$expr->var instanceof Variable || !is_string($expr->var->name)) {
			return null;
		}

		if (!$expr->expr instanceof Assign || !$this->isFormsStackPush($expr->expr->var)) {
			return null;
		}

		return [$expr->var, $expr->expr->expr];
	}

	/**
	 * @return array{Variable, Expr}|null
	 */
	private function matchProviderFormOpen(Expr $expr): ?array
	{
		if (!$this->patterns()->hasName(self::ROLE_FORM_OPEN, self::SHAPE_PROVIDER_BEGIN)) {
			return null;
		}

		if (!$expr instanceof MethodCall || !$this->isProviderCall($expr, self::PROVIDER_BEGIN)) {
			return null;
		}

		$arg = $expr->args[0] ?? null;
		if (!$arg instanceof Arg || !$arg->value instanceof Assign) {
			return null;
		}

		$assign = $arg->value;
		if (!$assign->var instanceof Variable || !is_string($assign->var->name)) {
			return null;
		}

		return [$assign->var, $assign->expr];
	}

	/**
	 * Matches {form $var}, an object or a name, and nette/forms 3.3's {form scope x}, which reads a nested scope's
	 * container by that name and types as the form named x here.
	 *
	 * @return array{string, Expr}|null
	 */
	private function matchDynamicFormSource(Expr $source): ?array
	{
		if (!$source instanceof Ternary || $source->if === null) {
			return null;
		}

		if (
			!$source->cond instanceof FuncCall
			|| !$this->isFuncCallNamed($source->cond, 'is_object')
			|| count($source->cond->args) !== 1
		) {
			return null;
		}

		$condArg = $source->cond->args[0];
		if (!$condArg instanceof Arg || !$condArg->value instanceof Assign) {
			return null;
		}

		$tmpAssign = $condArg->value;
		if (!$tmpAssign->var instanceof Variable || !is_string($tmpAssign->var->name)) {
			return null;
		}

		$tmpName = $tmpAssign->var->name;

		if (!$this->isVariableNamed($source->if, $tmpName)) {
			return null;
		}

		if (!$this->isUiControlLookup($source->else, $tmpName) && !$this->isScopeLookup($source->else, $tmpName)) {
			return null;
		}

		$name = $tmpAssign->expr;

		return [$name instanceof String_ ? 'form' : 'formObject', $name];
	}

	private function isUiControlLookup(Expr $expr, string $tmpName): bool
	{
		return $expr instanceof ArrayDimFetch
			&& GlobalPropertyFetchMatcher::matches($expr->var, 'uiControl')
			&& $this->isVariableNamed($expr->dim, $tmpName);
	}

	private function isScopeLookup(Expr $expr, string $tmpName): bool
	{
		if (!$expr instanceof Ternary || $expr->if === null) {
			return false;
		}

		if (!$expr->cond instanceof MethodCall || !$this->isProviderCall($expr->cond, self::PROVIDER_NESTED)) {
			return false;
		}

		$container = $this->matchContainerLookup($expr->if);

		return $container !== null
			&& $this->isVariableNamed($container, $tmpName)
			&& $this->isUiControlLookup($expr->else, $tmpName);
	}

	/**
	 * @return array<Stmt>|Echo_|null
	 */
	private function rebuildLabelIf(If_ $node)
	{
		if ($node->elseifs !== [] || $node->else !== null || count($node->stmts) !== 1) {
			return null;
		}

		$echo = $node->stmts[0];
		if (!$echo instanceof Echo_ || count($echo->exprs) !== 1) {
			return null;
		}

		$label = self::TEMP_RENAMES[self::ROLE_LABEL_TEMP];
		if ($this->isVariableNamed($node->cond, $label)) {
			$chain = $this->matchLabelChain($echo->exprs[0], self::LABEL_END, $label);

			return $chain === null || !$this->labelBound ? null : $echo;
		}

		$name = $this->matchLabelAssign($node->cond, $label);
		if ($name === null || $this->matchLabelOpening($echo->exprs[0], $label) === null) {
			$this->noteUnboundLabel($node->cond, $label);

			return null;
		}

		$this->labelBound = true;

		return [$this->labelAssign($name, $node->cond, $node), $echo];
	}

	/**
	 * Matches the opening of a paired label or a self-closing label with attributes, both chained onto the label the
	 * vendor macro assumes to be Html.
	 *
	 * @return array{Expr, MethodCall}|null
	 */
	private function matchLabelOpening(Expr $expr, string $label): ?array
	{
		return $this->matchLabelChain($expr, self::LABEL_START, $label)
			?? $this->matchLabelChain($expr, self::LABEL_ATTRIBUTES, $label);
	}

	/**
	 * @return array<Stmt>|Echo_|null
	 */
	private function rebuildLabelEcho(Echo_ $node)
	{
		$expr = $node->exprs[0];
		if (!$expr instanceof NullsafeMethodCall) {
			return null;
		}

		$label = self::TEMP_RENAMES[self::ROLE_LABEL_TEMP];
		$end = $this->matchLabelChain($expr, self::LABEL_END, $label);
		if ($end !== null && $this->isVariableNamed($end[0], $label)) {
			return $this->labelBound ? new Echo_([$end[1]], $node->getAttributes()) : null;
		}

		$start = $this->matchLabelOpening($expr, $label);
		if ($start === null) {
			return null;
		}

		$name = $this->matchLabelAssign($start[0], $label);
		if ($name === null) {
			$this->noteUnboundLabel($start[0], $label);

			return null;
		}

		$this->labelBound = true;

		return [$this->labelAssign($name, $start[0], $node), new Echo_([$start[1]], $node->getAttributes())];
	}

	/**
	 * Records a label temp not bound to Helpers::formLabel(), which may be null: its closing tag keeps the bridge's
	 * getLabel() assignment and both guards.
	 */
	private function noteUnboundLabel(Expr $expr, string $label): void
	{
		if ($expr instanceof Assign && $this->isVariableNamed($expr->var, $label)) {
			$this->labelBound = false;
		}
	}

	/**
	 * Matches the call chain of a label echo down to the label temp or its assignment, rebuilt without the
	 * nullsafe operators over the temp.
	 *
	 * @return array{Expr, MethodCall}|null
	 */
	private function matchLabelChain(Expr $expr, string $outer, string $label): ?array
	{
		$calls = [];
		$root = $expr;
		while ($root instanceof MethodCall || $root instanceof NullsafeMethodCall) {
			$calls[] = $root;
			$root = $root->var;
		}

		if ($calls === [] || !$calls[0]->name instanceof Identifier || $calls[0]->name->toString() !== $outer) {
			return null;
		}

		if (!$this->isVariableNamed($root, $label) && $this->matchLabelAssign($root, $label) === null) {
			return null;
		}

		$rebuilt = new Variable($label);
		foreach (array_reverse($calls) as $call) {
			$rebuilt = new MethodCall($rebuilt, $call->name, $call->args, $call->getAttributes());
		}

		return [$root, $rebuilt];
	}

	private function matchLabelAssign(Node $node, string $label): ?Expr
	{
		if (!$node instanceof Assign || !$this->isVariableNamed($node->var, $label)) {
			return null;
		}

		$getter = $node->expr;
		if (
			!$getter instanceof MethodCall
			|| !$getter->name instanceof Identifier
			|| !in_array($getter->name->toString(), self::LABEL_GETTERS, true)
		) {
			return null;
		}

		return $this->matchFieldCall($getter->var);
	}

	private function labelAssign(Expr $name, Node $replaced, Stmt $stmt): Expression
	{
		return new Expression(
			new Assign(
				new Variable(self::TEMP_RENAMES[self::ROLE_LABEL_TEMP]),
				$this->helperCall('formLabel', $name, $replaced),
			),
			$stmt->getAttributes(),
		);
	}

	/**
	 * Rebuilds {formContainer c} on a stack shape, whose lookup inside is reduced to Helpers::formField('c') already;
	 * the provider shape's begin() is a form open of Helpers::formContainer('c').
	 */
	private function rebuildContainerPush(Expr $expr): ?Assign
	{
		if (!$expr instanceof Assign || !$this->isFormsStackPush($expr->var)) {
			return null;
		}

		$inner = $expr->expr;
		if (!$inner instanceof Assign || !$inner->var instanceof Variable || !is_string($inner->var->name)) {
			return null;
		}

		$name = $this->matchHelperCall($inner->expr, 'formField');

		return $name === null ? null : new Assign($inner->var, $this->helperCall('formContainer', $name, $inner->expr));
	}

	private function isScopePlumbing(Expr $expr): bool
	{
		if ($expr instanceof StaticCall && $this->isRuntimeCall($expr, self::METHOD_INITIALIZE_FORM)) {
			return true;
		}

		if ($expr instanceof FuncCall && $this->isFormsStackCall($expr, 'array_pop')) {
			return true;
		}

		if ($expr instanceof MethodCall && $this->isProviderCall($expr, self::PROVIDER_END)) {
			return true;
		}

		if (!$expr instanceof Assign || !$this->isVariableNamed($expr->var, self::CONTAINER_VAR)) {
			return false;
		}

		$call = $expr->expr;

		return ($call instanceof MethodCall && $this->isProviderCall($call, self::PROVIDER_SCOPE))
			|| ($call instanceof FuncCall && $this->isFormsStackCall($call, 'end'));
	}

	private function isRenderCall(Expr $expr): bool
	{
		foreach (self::METHOD_RENDER as $method) {
			if ($expr instanceof StaticCall && $this->isRuntimeCall($expr, $method)) {
				return true;
			}

			if ($expr instanceof MethodCall && $this->isProviderCall($expr, $method)) {
				return true;
			}
		}

		return false;
	}

	private function matchFieldLookup(Expr $expr): ?Expr
	{
		$patterns = $this->patterns();

		if ($patterns->hasName(self::ROLE_FIELD_LOOKUP, self::SHAPE_STACK_OFFSET)) {
			return $this->matchStackOffset($expr);
		}

		if ($patterns->hasName(self::ROLE_FIELD_LOOKUP, self::SHAPE_RUNTIME_ITEM)) {
			return $this->matchRuntimeItem($expr);
		}

		assert($patterns->hasName(self::ROLE_FIELD_LOOKUP, self::SHAPE_PROVIDER_GET));

		return $this->matchProviderGet($expr, 1);
	}

	private function matchContainerLookup(Expr $expr): ?Expr
	{
		if (!$this->patterns()->hasName(self::ROLE_FIELD_LOOKUP, self::SHAPE_PROVIDER_GET)) {
			return null;
		}

		$name = $this->matchProviderGet($expr, 2);
		if ($name === null || !$expr instanceof MethodCall) {
			return null;
		}

		$typeArg = $expr->args[1];
		$type = $typeArg instanceof Arg ? $typeArg->value : null;

		return $type instanceof ClassConstFetch
			&& $type->class instanceof Name
			&& $type->class->toString() === self::CONTAINER_CLASS
			&& $type->name instanceof Identifier
			&& $type->name->toString() === 'class'
			? $name
			: null;
	}

	private function matchStackOffset(Expr $expr): ?Expr
	{
		if (!$expr instanceof ArrayDimFetch || $expr->dim === null) {
			return null;
		}

		if (!$expr->var instanceof FuncCall || !$this->isFormsStackCall($expr->var, 'end')) {
			return null;
		}

		return $expr->dim;
	}

	private function matchRuntimeItem(Expr $expr): ?Expr
	{
		if (!$expr instanceof StaticCall || !$this->isRuntimeCall($expr, self::METHOD_ITEM)) {
			return null;
		}

		if (count($expr->args) !== 2 || !$expr->args[0] instanceof Arg || !$expr->args[1] instanceof Arg) {
			return null;
		}

		return $this->isGlobal($expr->args[1]->value) ? $expr->args[0]->value : null;
	}

	private function matchProviderGet(Expr $expr, int $argCount): ?Expr
	{
		if (!$expr instanceof MethodCall || !$this->isProviderCall($expr, self::PROVIDER_GET)) {
			return null;
		}

		if (count($expr->args) !== $argCount) {
			return null;
		}

		$values = [];
		foreach ($expr->args as $arg) {
			if (!$arg instanceof Arg) {
				return null;
			}

			$values[] = $arg->value;
		}

		return $values[0] ?? null;
	}

	/**
	 * Rebuilds nette/forms 3.3.2's `forms->getLabelElement('x')` and `forms->getControlElement('x')` as the
	 * `forms->get('x')->getLabel()` and `->getControl()` of 3.3.1 the label and input stand-ins take.
	 */
	private function rebuildProviderElement(Expr $expr): ?MethodCall
	{
		if (
			!$expr instanceof MethodCall
			|| !$expr->name instanceof Identifier
			|| !$this->patterns()->hasName(self::ROLE_FIELD_LOOKUP, self::SHAPE_PROVIDER_GET)
		) {
			return null;
		}

		$getter = self::PROVIDER_ELEMENT_GETTERS[$expr->name->toString()] ?? null;
		if (
			$getter === null
			|| !$this->isProviderCall($expr, $expr->name->toString())
			|| count($expr->args) !== 1
			|| !$expr->args[0] instanceof Arg
		) {
			return null;
		}

		return new MethodCall(
			$this->helperCall('formField', $expr->args[0]->value, $expr),
			new Identifier($getter),
			[],
			$expr->getAttributes(),
		);
	}

	private function isProviderCall(MethodCall $call, string $method): bool
	{
		if (!$call->name instanceof Identifier || $call->name->toString() !== $method) {
			return false;
		}

		foreach ($this->patterns()->names(self::ROLE_FORMS_PROVIDER) as $provider) {
			if (GlobalPropertyFetchMatcher::matches($call->var, $provider)) {
				return true;
			}
		}

		return false;
	}

	private function isRuntimeCall(StaticCall $call, string $method): bool
	{
		return $call->class instanceof Name
			&& $call->name instanceof Identifier
			&& $call->name->toString() === $method
			&& $this->patterns()->isStaticCall(self::ROLE_RUNTIME, $call->class->toString(), $method);
	}

	private function isFormsStackCall(FuncCall $call, string $function): bool
	{
		return $this->isFuncCallNamed($call, $function)
			&& count($call->args) === 1
			&& $call->args[0] instanceof Arg
			&& $this->isFormsStack($call->args[0]->value);
	}

	private function isFormsStackPush(Expr $expr): bool
	{
		return $expr instanceof ArrayDimFetch && $expr->dim === null && $this->isFormsStack($expr->var);
	}

	private function isFormsStack(Expr $expr): bool
	{
		foreach ($this->patterns()->names(self::ROLE_STACK_PROVIDER) as $provider) {
			if (GlobalPropertyFetchMatcher::matches($expr, $provider)) {
				return true;
			}
		}

		return false;
	}

	private function isGlobal(Expr $expr): bool
	{
		return $expr instanceof PropertyFetch
			&& $expr->name instanceof Identifier
			&& $expr->name->toString() === 'global'
			&& $expr->var instanceof Variable
			&& $expr->var->name === 'this';
	}

	/**
	 * Rebuilds the part getter {input x:$key} and {label x:$key /} call, which only a choice control declares, as
	 * Helpers::formFieldPart(), which keeps the key acceptable when the control stays unresolved.
	 */
	private function rebuildPartGetter(Expr $expr): ?MethodCall
	{
		if (
			!$expr instanceof MethodCall
			|| !$expr->name instanceof Identifier
			|| !in_array($expr->name->toString(), self::PART_GETTERS, true)
			|| $expr->args === []
		) {
			return null;
		}

		$name = $this->matchHelperCall($expr->var, 'formField') ?? $this->matchDynamicInput($expr->var);
		if ($name === null) {
			return null;
		}

		return new MethodCall(
			$this->helperCall('formFieldPart', $name, $expr->var),
			$expr->name,
			$expr->args,
			$expr->getAttributes(),
		);
	}

	private function matchFieldCall(Expr $expr): ?Expr
	{
		return $this->matchDynamicInput($expr)
			?? $this->matchHelperCall($expr, 'formField')
			?? $this->matchHelperCall($expr, 'formFieldPart');
	}

	private function matchDynamicInput(Expr $expr): ?Expr
	{
		return $this->dynamicInputBound && $this->isVariableNamed($expr, self::TEMP_RENAMES[self::ROLE_INPUT_TEMP])
			? $expr
			: null;
	}

	/** Matches Latte 2 {input $x}/{label $x}/n:name=$x: `is_object($ʟ_tmp = $x) ? $ʟ_tmp : end(formsStack)[$ʟ_tmp]`. */
	private function matchDynamicFieldReference(Expr $expr): ?Expr
	{
		if (!$expr instanceof Ternary || !$this->isVariableNamed($expr->if, self::DYNAMIC_TEMP)) {
			return null;
		}

		if (
			!$expr->cond instanceof FuncCall
			|| !$this->isFuncCallNamed($expr->cond, 'is_object')
			|| count($expr->cond->args) !== 1
			|| !$expr->cond->args[0] instanceof Arg
		) {
			return null;
		}

		$tmpAssign = $expr->cond->args[0]->value;
		if (!$tmpAssign instanceof Assign || !$this->isVariableNamed($tmpAssign->var, self::DYNAMIC_TEMP)) {
			return null;
		}

		return $this->isVariableNamed(
			$this->matchFieldLookup($expr->else),
			self::DYNAMIC_TEMP,
		)
			? $tmpAssign->expr
			: null;
	}

	/**
	 * Records the binding of `$ʟ_input = [$_input =] <field>`: the name of a static reference, or the temp of a
	 * dynamic one, which is the one handle on the field.
	 */
	private function noteInputBinding(Expr $expr): void
	{
		if (
			!$expr instanceof Assign
			|| !$this->isVariableNamed($expr->var, self::TEMP_RENAMES[self::ROLE_INPUT_TEMP])
		) {
			return;
		}

		$value = $expr->expr;
		while ($value instanceof Assign) {
			$value = $value->expr;
		}

		$this->dynamicInputBound = $value instanceof StaticCall
			&& $value->getAttribute(self::DYNAMIC_FIELD_ATTRIBUTE) === true;
		$this->inputBinding = $this->dynamicInputBound ? $expr->var : $this->matchHelperCall($value, 'formField');
	}

	/**
	 * Rebuilds the `$ʟ_input->getControl()->getHtml()` of <select n:name> and <textarea n:name>, which the vendor
	 * macro assumes to be Html like an attributed input.
	 */
	private function rebuildControlHtml(Expr $expr): ?MethodCall
	{
		if (
			!$expr instanceof MethodCall
			|| !$expr->name instanceof Identifier
			|| $expr->name->toString() !== 'getHtml'
			|| !$expr->var instanceof MethodCall
			|| !$expr->var->name instanceof Identifier
			|| $expr->var->name->toString() !== 'getControl'
			|| $expr->var->args !== []
			|| $this->inputBinding === null
			|| !$this->isVariableNamed($expr->var->var, self::TEMP_RENAMES[self::ROLE_INPUT_TEMP])
		) {
			return null;
		}

		$name = $this->inputBinding instanceof String_
			? new String_($this->inputBinding->value)
			: new Variable(self::TEMP_RENAMES[self::ROLE_INPUT_TEMP]);

		return new MethodCall(
			$this->helperCall('formInput', $name, $expr->var),
			$expr->name,
			$expr->args,
			$expr->getAttributes(),
		);
	}

	private function matchHelperCall(Expr $expr, string $method): ?Expr
	{
		if (
			!$expr instanceof StaticCall
			|| !$expr->class instanceof FullyQualified
			|| $expr->class->toString() !== self::HELPERS_CLASS
			|| !$expr->name instanceof Identifier
			|| $expr->name->toString() !== $method
			|| count($expr->args) !== 1
		) {
			return null;
		}

		$arg = $expr->args[0];

		return $arg instanceof Arg ? $arg->value : null;
	}

	/**
	 * Rebuilds {input x, attrs}, which chains addAttributes() onto a control declared Html|string, as a typed alias
	 * of formField('x')->getControl(Part)().
	 */
	private function rebuildAttributedInput(Expr $expr): ?MethodCall
	{
		if (
			!$expr instanceof MethodCall
			|| !$expr->name instanceof Identifier
			|| $expr->name->toString() !== 'addAttributes'
		) {
			return null;
		}

		$control = $expr->var;
		if (
			!$control instanceof MethodCall
			|| !$control->name instanceof Identifier
			|| !in_array($control->name->toString(), self::CONTROL_GETTERS, true)
			|| count($control->args) !== ($control->name->toString() === 'getControl' ? 0 : 1)
		) {
			return null;
		}

		$name = $this->matchFieldCall($control->var);
		if ($name === null) {
			return null;
		}

		$args = [$name];
		foreach ($control->args as $arg) {
			if (!$arg instanceof Arg) {
				return null;
			}

			$args[] = $arg->value instanceof String_ ? new String_($arg->value->value) : $arg->value;
		}

		return new MethodCall(
			$this->helperCall('formInput', $args, $control),
			$expr->name,
			$expr->args,
			$expr->getAttributes(),
		);
	}

	/**
	 * @param Expr|list<Expr> $args
	 */
	private function helperCall(string $method, $args, Node $replaced): StaticCall
	{
		$attributes = [];
		if ($replaced->hasAttribute('startLine')) {
			$attributes['startLine'] = $replaced->getStartLine();
			$attributes['endLine'] = $replaced->getEndLine();
		}

		$scope = $this->scopes->current();
		if ($scope !== null) {
			$attributes[FormScopes::ATTRIBUTE] = $scope;
		}

		return new StaticCall(
			new FullyQualified(self::HELPERS_CLASS),
			new Identifier($method),
			array_map(static fn (Expr $arg): Arg => new Arg($arg), is_array($args) ? $args : [$args]),
			$attributes,
		);
	}

	private function isFuncCallNamed(FuncCall $node, string $name): bool
	{
		return $node->name instanceof Name && $node->name->toString() === $name;
	}

	private function isVariableNamed(?Node $node, string $name): bool
	{
		return $node instanceof Variable && $node->name === $name;
	}

}
