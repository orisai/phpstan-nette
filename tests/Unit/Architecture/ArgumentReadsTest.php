<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Architecture;

use FilesystemIterator;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function array_diff_key;
use function array_keys;
use function assert;
use function file_get_contents;
use function ksort;
use function str_replace;
use function strlen;
use function substr;

/**
 * Every method reading the arguments of a call asks first whether the call creates a closure (`f(...)`, `f(1, ?)`), or
 * is listed with why no such call reaches it.
 */
final class ArgumentReadsTest extends BaseTestCase
{

	private const Message = '`f(...)` and `f(1, ?)` are call nodes that call nothing, with arguments that are no Arg: ask'
		. ' isPartialFunctionApplication() (true for both) before reading them, or list the method here with why none'
		. ' reaches it. isFirstClassCallable() is true for `f(...)` alone.';

	public function testArgumentsAreReadOfCallsOnly(): void
	{
		$unguarded = [];
		foreach (self::methods() as $name => $method) {
			if (self::readsArguments($method) && !self::calls($method, 'isPartialFunctionApplication')) {
				$unguarded[$name] = true;
			}
		}

		self::assertSame([], array_keys(array_diff_key($unguarded, self::guardedByCallers())), self::Message);
		self::assertSame(
			[],
			array_keys(array_diff_key(self::guardedByCallers(), $unguarded)),
			'Listed, but it reads no arguments or asks by itself.',
		);
	}

	public function testAFirstClassCallableIsToldApartOnlyWhereAPartialApplicationDiffers(): void
	{
		$asking = [];
		foreach (self::methods() as $name => $method) {
			if (self::calls($method, 'isFirstClassCallable')) {
				$asking[$name] = true;
			}
		}

		self::assertSame(array_keys(self::tellingApart()), array_keys($asking), self::Message);
	}

	private static function readsArguments(ClassMethod $method): bool
	{
		if (self::calls($method, 'getArgs')) {
			return true;
		}

		$read = (new NodeFinder())->findFirst(
			[$method],
			static fn (Node $node): bool => $node instanceof Expr\PropertyFetch
				&& $node->name instanceof Identifier
				&& $node->name->name === 'args',
		);
		$checked = (new NodeFinder())->findFirst(
			[$method],
			static fn (Node $node): bool => $node instanceof Expr\Instanceof_
				&& $node->class instanceof Name
				&& $node->class->getLast() === 'Arg',
		);

		return $read !== null && $checked === null;
	}

	private static function calls(ClassMethod $method, string $called): bool
	{
		return (new NodeFinder())->findFirst(
			[$method],
			static fn (Node $node): bool => $node instanceof Expr\MethodCall
				&& $node->name instanceof Identifier
				&& $node->name->name === $called,
		) !== null;
	}

	/**
	 * @return array<string, ClassMethod> by file and method
	 */
	private static function methods(): array
	{
		$root = __DIR__ . '/../../../src';
		$parser = (new ParserFactory())->createForNewestSupportedVersion();
		$methods = [];
		$files = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
		);
		foreach ($files as $file) {
			assert($file instanceof SplFileInfo);
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
			$nodes = $parser->parse((string) file_get_contents($file->getPathname())) ?? [];
			foreach ((new NodeFinder())->findInstanceOf($nodes, ClassMethod::class) as $method) {
				$methods[$path . '::' . $method->name->name] = $method;
			}
		}

		ksort($methods);

		return $methods;
	}

	/**
	 * @return array<string, string> method => why only a real call reaches it
	 */
	private static function guardedByCallers(): array
	{
		return [
			'Component/Attachment/ParentAccessorReturnTypeExtension.php::getTypeFromMethodCall' => 'PHPStan asks it of calls only',
			'Component/ComponentAddsDumpRule.php::processNode' => 'PHPStan asks it of calls only',
			'Component/Shape/ComponentPath.php::argumentNames' => 'Every caller holds a real call',
			'Component/Tracing/AttachmentTraceHooks.php::argument' => 'The tracer hands it real calls only',
			'Component/Tracing/AttachmentTraceHooks.php::monitored' => 'The tracer hands it real calls only',
			'Component/Tracing/AttachmentTraceHooks.php::noAncestor' => 'lookupRead() asks',
			'Component/Tree/ComponentOffsetExistsTypeSpecifyingExtension.php::specifyTypes' => 'PHPStan asks it of calls only',
			'Component/Tree/ComponentReadTypeResolver.php::dynamicRead' => 'read() asks',
			'Component/Tree/ComponentReadTypeResolver.php::nullableRead' => 'read() asks',
			'Dic/DeadCode/ContainerUsageVisitor.php::recordGhostInitializer' => 'Reads the compiled container',
			'Dic/DeadCode/ContainerUsageVisitor.php::serviceName' => 'Reads the compiled container',
			'Dic/Inject/InjectInstantiationCollector.php::instantiated' => 'PHPStan asks it of calls only',
			'Dic/Type/FindByTagReturnTypeExtension.php::getTypeFromMethodCall' => 'PHPStan asks it of calls only',
			'Dic/Type/FindByTypeReturnTypeExtension.php::getTypeFromMethodCall' => 'PHPStan asks it of calls only',
			'Dic/Type/GetParametersReturnTypeExtension.php::getTypeFromMethodCall' => 'PHPStan asks it of calls only',
			'Dic/Type/GetServiceTypeReturnTypeExtension.php::getTypeFromMethodCall' => 'PHPStan asks it of calls only',
			'Dic/Type/HasServiceReturnTypeExtension.php::getTypeFromMethodCall' => 'PHPStan asks it of calls only',
			'Dic/Type/HasServiceTypeSpecifyingExtension.php::specifyTypes' => 'PHPStan asks it of calls only',
			'Dic/Type/ServiceReturnTypeExtension.php::getTypeFromMethodCall' => 'PHPStan asks it of calls only',
			'Dic/Type/TypeLookupReturnTypeExtension.php::getTypeFromMethodCall' => 'PHPStan asks it of calls only',
			'Forms/Component/ComponentModelAccessDynamicReturnTypeExtension.php::createComponentFallback' => 'PHPStan asks it of calls only',
			'Forms/Component/ComponentModelAccessDynamicReturnTypeExtension.php::dynamicRead' => 'PHPStan asks it of calls only',
			'Forms/Component/ComponentModelAccessDynamicReturnTypeExtension.php::getTypeFromMethodCallUntracked' => 'PHPStan asks it of calls only',
			'Forms/Component/ComponentModelAccessDynamicReturnTypeExtension.php::immediateFilter' => 'PHPStan asks it of calls only',
			'Forms/Component/ComponentModelAccessDynamicReturnTypeExtension.php::visible' => 'PHPStan asks it of calls only',
			'Forms/Component/ComponentModelAccessDynamicReturnTypeExtension.php::withPresence' => 'PHPStan asks it of calls only',
			'Forms/Component/ContainerModel.php::componentAccessKey' => 'isComponentAccessCall() asks',
			'Forms/Component/ContainerModel.php::onSubmitArgument' => 'The caller asks',
			'Forms/Component/ContainerModel.php::resolveFromFormShapeReceiver' => 'PHPStan asks it of calls only',
			'Forms/Component/ContainerModel.php::splitContainerOffset' => 'isComponentAccessCall() asks',
			'Forms/Component/ContainerModel.php::throwsByDefault' => 'resolveButtonFormShape() asks',
			'Forms/Component/FormGetValuesDynamicReturnTypeExtension.php::getTypeFromMethodCallUntracked' => 'PHPStan asks it of calls only',
			'Forms/Component/FormGetValuesDynamicReturnTypeExtension.php::returnKind' => 'PHPStan asks it of calls only',
			'Forms/Inference/FormAccessExpressionTypeResolver.php::answered' => 'readsChildByName() asks',
			'Forms/Inference/FormAccessExpressionTypeResolver.php::getValueType' => 'methodCallType() asks',
			'Forms/Inference/FormAccessExpressionTypeResolver.php::getValuesType' => 'methodCallType() asks',
			'Forms/Rule/ChoiceItemsRule.php::itemsOf' => 'PHPStan asks it of calls only',
			'Forms/Rule/ComponentNameRegistrationRule.php::nameArgument' => 'PHPStan asks it of calls only',
			'Forms/Rule/FormCloneRule.php::attachedHandler' => 'monitoringForms() asks',
			'Forms/Rule/FormCloneRule.php::monitorsParent' => 'monitoringForms() asks',
			'Forms/Rule/FormWriteAccessRule.php::processSetValue' => 'PHPStan asks it of calls only',
			'Forms/Rule/FormWriteAccessRule.php::processSetValues' => 'PHPStan asks it of calls only',
			'Forms/Tracing/FormsTraceHooks.php::allocation' => 'The tracer hands it real calls only',
			'Forms/Tracing/FormsTraceHooks.php::keepRowFactory' => 'The tracer hands it real calls only',
			'Forms/Tracing/FormsTraceHooks.php::modified' => 'The tracer hands it real calls only',
			'Forms/Tracing/FormsTraceHooks.php::probed' => 'The tracer hands it real calls only',
			'Forms/Tracing/FormsTraceHooks.php::replicatorClick' => 'The tracer hands it real calls only',
			'Forms/Tracing/FormsTraceHooks.php::taggedClass' => 'The tracer hands it real calls only',
			'Latte/Bridge/TemplateClassCandidates.php::candidatesOfLeaves' => 'isTrustedCreateTemplateCall() asks',
			'Latte/Bridge/TemplateClassCandidates.php::createTemplateControlShape' => 'isTrustedCreateTemplateCall() asks',
			'Latte/Bridge/Tracing/TemplateEffects.php::extensionEffects' => 'The caller asks',
			'Latte/Bridge/Tracing/TemplateEffects.php::locatedRenders' => 'namedCalls() asks',
			'Latte/Bridge/Tracing/TemplateEffects.php::macroEffect' => 'The caller asks',
			'Latte/Bridge/Tracing/TemplateEffects.php::originIdentity' => 'Takes a call without arguments, a partial application has one',
			'Latte/Bridge/Tracing/TemplateEffects.php::parameterEffects' => 'The caller asks',
			'Latte/Bridge/Tracing/TemplateEffects.php::passedNames' => 'namedCalls() asks',
			'Latte/Bridge/Tracing/TemplateEffects.php::recordBindings' => 'namedCalls() asks',
			'Latte/Bridge/Tracing/TemplateEffects.php::shortCodeOf' => 'Takes a call without arguments, a partial application has one',
			'Latte/DeadCode/TemplateUsageProvider.php::parameterWrites' => 'PHPStan asks it of calls only',
			'Latte/Postprocess/BlockEntryScopes.php::argumentsIn' => 'Reads the code Latte generates',
			'Latte/Postprocess/BlockEntryScopes.php::renderedIn' => 'Reads the code Latte generates',
			'Latte/Postprocess/DeclarationInjector.php::dropParamsExtract' => 'Reads the code Latte generates',
			'Latte/Postprocess/DeclarationInjector.php::isGetDefinedVarsCall' => 'Reads the code Latte generates',
			'Latte/Postprocess/Eliminator/AttrShellEliminator.php::isBareFuncCallExpr' => 'Reads the code Latte generates',
			'Latte/Postprocess/Eliminator/AttrShellEliminator.php::isBareObStart' => 'Reads the code Latte generates',
			'Latte/Postprocess/Eliminator/BlockDispatchEliminator.php::buildSnippetIdCall' => 'Reads the code Latte generates',
			'Latte/Postprocess/Eliminator/BlockDispatchEliminator.php::extractExtraValues' => 'Reads the code Latte generates',
			'Latte/Postprocess/Eliminator/BlockDispatchEliminator.php::isParentBlockCall' => 'Reads the code Latte generates',
			'Latte/Postprocess/Eliminator/BlockDispatchEliminator.php::isRenderBlockCall' => 'Reads the code Latte generates',
			'Latte/Postprocess/Eliminator/BlockDispatchEliminator.php::isSnippetGetHtmlIdCall' => 'Reads the code Latte generates',
			'Latte/Postprocess/Eliminator/BlockDispatchEliminator.php::matchCopyBlockLayer' => 'Reads the code Latte generates',
			'Latte/Postprocess/Eliminator/BlockDispatchEliminator.php::matchLeaveBlockLayerShell' => 'Reads the code Latte generates',
			'Latte/Postprocess/Eliminator/BlockDispatchEliminator.php::matchSnippetEnter' => 'Reads the code Latte generates',
			'Latte/Postprocess/Eliminator/BlockDispatchEliminator.php::matchSnippetLeaveShell' => 'Reads the code Latte generates',
			'Latte/Postprocess/Eliminator/CaptureEliminator.php::isBareFuncCallExpr' => 'Reads the code Latte generates',
			'Latte/Postprocess/Eliminator/ControlFlowEliminator.php::isBareFuncCallExpr' => 'Reads the code Latte generates',
			'Latte/Postprocess/Eliminator/DevTagEliminator.php::keptArgStatements' => 'Reads the code Latte generates',
			'Latte/Postprocess/Eliminator/EscapingEliminator.php::leaveNode' => 'Reads the code Latte generates',
			'Latte/Postprocess/Eliminator/EscapingEliminator.php::unwrapStaticCall' => 'Reads the code Latte generates',
			'Latte/Postprocess/Eliminator/FormsMacroEliminator.php::isFormRestore' => 'Reads the code Latte generates',
			'Latte/Postprocess/Eliminator/FormsMacroEliminator.php::matchLabelChain' => 'Reads the code Latte generates',
			'Latte/Postprocess/Eliminator/FormsMacroEliminator.php::rebuildControlHtml' => 'Reads the code Latte generates',
			'Latte/Postprocess/Eliminator/FormsMacroEliminator.php::rebuildPartGetter' => 'Reads the code Latte generates',
			'Latte/Postprocess/Eliminator/IteratorEliminator.php::isIteratorRestore' => 'Reads the code Latte generates',
			'Latte/Postprocess/Eliminator/PrologEliminator.php::isGetDefinedVarsCall' => 'Reads the code Latte generates',
			'Latte/Postprocess/Eliminator/PrologEliminator.php::isThisMethodCall' => 'Reads the code Latte generates',
			'Latte/Postprocess/Eliminator/PrologEliminator.php::leaveNode' => 'Reads the call it has built',
			'Latte/Postprocess/Eliminator/UiMacroEliminator.php::cacheCall' => 'Reads the code Latte generates',
			'Latte/Postprocess/Eliminator/UiMacroEliminator.php::leaveNode' => 'Reads the code Latte generates',
			'Latte/Postprocess/FilterRewriter.php::isFilterContentCall' => 'Reads the code Latte generates',
			'Latte/Postprocess/FilterRewriter.php::rewriteConvertToCall' => 'Reads the code Latte generates',
			'Latte/Postprocess/FormCheckMarker.php::enterNode' => 'Reads the code Latte generates',
			'Latte/Postprocess/GuardedBlockScanner.php::renderedBlock' => 'Reads the code Latte generates',
			'Latte/Postprocess/ImplicitBindingPruner.php::chain' => 'Collects the variables of whatever the arguments are',
			'Latte/Rule/IncludeTypeMismatchRule.php::processNode' => 'PHPStan asks it of calls only',
			'Latte/Rule/IncludeTypeMismatchRule.php::siteOf' => 'PHPStan asks it of calls only',
			'Latte/Rule/LatteConventionNameCollector.php::processNode' => 'PHPStan asks it of calls only',
			'Latte/Rule/LatteDebugDumpRule.php::classConstantArgument' => 'PHPStan asks it of calls only',
			'Latte/Rule/LatteDebugDumpRule.php::dumpVarOrigin' => 'PHPStan asks it of calls only',
			'Latte/Rule/LatteDiagnosticRule.php::constantStringArg' => 'PHPStan asks it of calls only',
			'Latte/Type/BlockArgumentReturnTypeExtension.php::getTypeFromStaticMethodCall' => 'PHPStan asks it of calls only',
			'Latte/Type/FormHelperObjectReturnTypeExtension.php::getTypeFromStaticMethodCall' => 'PHPStan asks it of calls only',
			'LatteForms/FormMacroNameCollector.php::processNode' => 'PHPStan asks it of calls only',
			'LatteForms/FormMacroTypeResolver.php::lineOf' => 'Reads the code Latte generates',
			'LatteForms/FormMacroValueRule.php::processNode' => 'PHPStan asks it of calls only',
			'LatteForms/FormOpeningCollector.php::processNode' => 'PHPStan asks it of calls only',
			'LatteForms/FormTagCheckCollector.php::pathOf' => 'FormCheckMarker keeps real calls only',
			'LatteLink/TemplateLinkRule.php::processNode' => 'PHPStan asks it of calls only',
			'Link/Rule/LinkCallRule.php::processNode' => 'PHPStan asks it of calls only',
			'NetteTracing/ComponentTree/ComponentTreeModel.php::literalsOf' => 'isStrval() asks',
			'NetteTracing/NetteModel.php::boundaryCall' => 'The tracer hands it real calls only',
			'NetteTracing/NetteModel.php::lifecycleValue' => 'Takes a call without arguments, a partial application has one',
		];
	}

	/**
	 * @return array<string, string> method => what a partial application differs in there
	 */
	private static function tellingApart(): array
	{
		return [
			'Component/Access/Callbacks.php::isOwn' => '`[$this, f(...)]` names one method',
			'Component/Adds/ComponentAddExtractor.php::callableCallee' => 'the callee called with the arguments as they come',
			'Component/Tree/HandlerSenders.php::names' => 'the handler is called with the sender first',
			'Forms/Tracing/FormsTraceHooks.php::handlerName' => 'the handler is called with the form first',
			'Forms/Tracing/TracedFormShapes.php::rowMethod' => 'the method is called with the row first',
			'Latte/Postprocess/FilterRewriter.php::matchFunctionCallable' => 'generated by Latte, never partial',
		];
	}

}
