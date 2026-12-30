<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Inference;

use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function array_keys;
use function dirname;
use function in_array;
use function is_array;
use function json_decode;
use function preg_replace;
use function sort;
use function str_replace;
use function strlen;
use function substr;
use const JSON_THROW_ON_ERROR;
use const PHP_BINARY;

/**
 * Every certain missing component of the Forms fixtures, with why its shape is complete for the object read; any other
 * read must be the possibly tier.
 */
final class CertainMissingComponentGuardTest extends BaseTestCase
{

	/** The read follows the adds in the method building the form, at the time it runs. */
	private const BUILDER = 'builder';

	/**
	 * A read of a component is the shape of its createComponent<Name>() factory with the adds of other code folded in.
	 */
	private const COMPONENT_READ = 'component read';

	/** A handler registered by a createComponent<Name>() factory returning the form: the same folded shape. */
	private const FACTORY_HANDLER = 'handler of a factory';

	/**
	 * A read the traced shape answers (`forms.internals.tracedShapes`): handlers, generated factories, private methods
	 * given closed forms and locals at the read.
	 */
	private const TRACED = 'traced';

	/**
	 * A handler's parameter is the object it was registered on, and so is what the handler hands to the helpers it
	 * calls.
	 */
	private const HANDLER_SENDER = 'handler sender';

	/**
	 * A read on a presenter or control of a name nothing can add to an object of its class (Component\Adds); a child
	 * read is never a presenter.
	 */
	private const NO_OUTSIDE_ADD = 'no outside add';

	private const IDENTIFIERS = [
		'orisai.nette.component.noSuchComponent',
		'orisai.nette.component.possiblyNoSuchComponent',
	];

	private const CERTAIN = [
		// phpcs:disable SlevomatCodingStandard.Files.LineLength.LineTooLong
		'Unit/Forms/Component/Fixtures/DumpType/CmFormLevelShapeCarries.php:35' => self::COMPONENT_READ,
		'Unit/Forms/Component/Fixtures/DumpType/CmFormLevelShapeCarries.php:36' => self::COMPONENT_READ,
		'Unit/Forms/Component/Fixtures/DumpType/FmNewInstanceFormIsTraced.php:33' => self::TRACED,
		'Unit/Forms/Component/Fixtures/DumpType/FormShapeTypeNullBailStaysIComponent.php:25' => self::COMPONENT_READ,
		'Unit/Forms/Component/Fixtures/DumpType/MAbstractHookOverrideFollowed.php:22' => self::COMPONENT_READ,
		'Unit/Forms/Component/Fixtures/DumpType/MAbstractHookOverrideFollowed.php:38' => self::COMPONENT_READ,
		'Unit/Forms/Component/Fixtures/DumpType/MAbstractHookOverrideFollowed.php:54' => self::COMPONENT_READ,
		'Unit/Forms/Component/Fixtures/DumpType/MAbstractOwnerReadThroughConcrete.php:99' => self::COMPONENT_READ,
		'Unit/Forms/Component/Fixtures/DumpType/MBareOwnerReceivers.php:100' => self::COMPONENT_READ,
		'Unit/Forms/Component/Fixtures/DumpType/MBareOwnerReceivers.php:112' => self::COMPONENT_READ,
		'Unit/Forms/Component/Fixtures/DumpType/MBareOwnerReceivers.php:137' => self::COMPONENT_READ,
		'Unit/Forms/Component/Fixtures/DumpType/MBareOwnerReceivers.php:67' => self::COMPONENT_READ,
		'Unit/Forms/Component/Fixtures/DumpType/MBareOwnerReceivers.php:93' => self::COMPONENT_READ,
		'Unit/Forms/Component/Fixtures/DumpType/MButtonGetFormInClickHandler.php:35' => self::BUILDER,
		'Unit/Forms/Component/Fixtures/DumpType/MCallbackTimingKeepsFormsSeparate.php:55' => self::COMPONENT_READ,
		'Unit/Forms/Component/Fixtures/DumpType/MCallbackTimingKeepsFormsSeparate.php:56' => self::COMPONENT_READ,
		'Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:136' => self::COMPONENT_READ,
		'Unit/Forms/Component/Fixtures/DumpType/MExternalMutationInHandlerValues.php:32' => self::COMPONENT_READ,
		'Unit/Forms/Component/Fixtures/DumpType/MHookEarlyReturnKeepsOptional.php:57' => self::COMPONENT_READ,
		'Unit/Forms/Component/Fixtures/DumpType/MLateStaticFieldName.php:46' => self::COMPONENT_READ,
		'Unit/Forms/Component/Fixtures/DumpType/MNoLocalFormInFile.php:44' => self::TRACED,
		'Unit/Forms/Component/Fixtures/DumpType/MOffsetWrittenFactoryContainer.php:54' => self::COMPONENT_READ,
		'Unit/Forms/Component/Fixtures/DumpType/MPassiveReaderHelperKeepsShapeClosed.php:65' => self::COMPONENT_READ,
		'Unit/Forms/Component/Fixtures/DumpType/MSharedHelperDynamicContainerKeepsFormsSeparate.php:52' => self::COMPONENT_READ,
		'Unit/Forms/Component/Fixtures/DumpType/MSharedHelperDynamicContainerKeepsFormsSeparate.php:53' => self::COMPONENT_READ,
		'Unit/Forms/Component/Fixtures/DumpType/MSharedHelperKeepsFormsSeparate.php:54' => self::COMPONENT_READ,
		'Unit/Forms/Component/Fixtures/DumpType/MSharedHelperKeepsFormsSeparate.php:55' => self::COMPONENT_READ,
		'Unit/Forms/Component/Fixtures/DumpType/MStoredFormCopy.php:61' => self::TRACED,
		'Unit/Forms/Component/Fixtures/DumpType/MUnfollowedFactoryResult.php:71' => self::TRACED,
		'Unit/Forms/Component/Fixtures/DumpType/NumericNamesResolve.php:39' => self::COMPONENT_READ,
		'Unit/Forms/Component/Fixtures/DumpType/NumericNamesResolve.php:40' => self::COMPONENT_READ,
		'Unit/Forms/Component/Fixtures/DumpType/PlainFileVariableClassScoping.php:42' => self::TRACED,
		'Unit/Forms/Component/Fixtures/DumpType/PlainFileVariableClassScoping.php:56' => self::TRACED,
		'Unit/Forms/Component/Fixtures/DumpType/TreeTypesOnlyNarrow.php:73' => self::NO_OUTSIDE_ADD,
		'Unit/Forms/Component/Fixtures/DumpType/TwoFormsOneFactory.php:31' => self::TRACED,
		'Unit/Forms/Component/Fixtures/DumpType/UndeclaredFactoryReturnStaysIComponent.php:35' => self::TRACED,
		'Unit/Forms/Inference/Fixtures/InvalidCode.php:114' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/InvalidCode.php:72' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/AliasedFormOpen.php:100' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/AliasedFormOpen.php:37' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/AliasedFormOpen.php:76' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/CallResultReads.php:27' => self::TRACED,
		'Unit/Forms/Inference/Fixtures/Rule/CallResultReads.php:29' => self::TRACED,
		'Unit/Forms/Inference/Fixtures/Rule/CallResultReads.php:31' => self::TRACED,
		'Unit/Forms/Inference/Fixtures/Rule/CallResultReads.php:33' => self::TRACED,
		'Unit/Forms/Inference/Fixtures/Rule/CallResultReads.php:40' => self::TRACED,
		'Unit/Forms/Inference/Fixtures/Rule/CaughtReads.php:48' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/ClosuresInPlace.php:136' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/ClosuresInPlace.php:173' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/ClosuresInPlace.php:184' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/ClosuresInPlace.php:21' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/ClosuresInPlace.php:249' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/ClosuresInPlace.php:361' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/ClosuresInPlace.php:40' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/ClosuresInPlace.php:417' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/ClosuresInPlace.php:49' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/ClosuresInPlace.php:79' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/ClosuresInPlace.php:89' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/ComponentPathAccess.php:190' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/ComponentPathAccess.php:244' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/ComponentPathAccess.php:30' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/ComponentPathAccess.php:40' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/ComponentPathAccess.php:50' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/ComponentPathAccess.php:85' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/ComponentPathAccess.php:96' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/CustomControlWrite.php:29' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:305' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:337' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:347' => self::TRACED,
		'Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:357' => self::TRACED,
		'Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:59' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:67' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:75' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/HandlerContextExistence.php:264' => self::FACTORY_HANDLER,
		'Unit/Forms/Inference/Fixtures/Rule/HandlerHelperForm.php:180' => self::HANDLER_SENDER,
		'Unit/Forms/Inference/Fixtures/Rule/HandlerHelperForm.php:191' => self::HANDLER_SENDER,
		'Unit/Forms/Inference/Fixtures/Rule/HandlerHelperForm.php:43' => self::HANDLER_SENDER,
		'Unit/Forms/Inference/Fixtures/Rule/HandlerHelperForm.php:80' => self::HANDLER_SENDER,
		'Unit/Forms/Inference/Fixtures/Rule/HandlerHelperVariations.php:102' => self::FACTORY_HANDLER,
		'Unit/Forms/Inference/Fixtures/Rule/HandlerHelperVariations.php:107' => self::HANDLER_SENDER,
		'Unit/Forms/Inference/Fixtures/Rule/HandlerHelperVariations.php:127' => self::FACTORY_HANDLER,
		'Unit/Forms/Inference/Fixtures/Rule/HandlerHelperVariations.php:133' => self::HANDLER_SENDER,
		'Unit/Forms/Inference/Fixtures/Rule/HandlerHelperVariations.php:153' => self::FACTORY_HANDLER,
		'Unit/Forms/Inference/Fixtures/Rule/HandlerHelperVariations.php:159' => self::HANDLER_SENDER,
		'Unit/Forms/Inference/Fixtures/Rule/HandlerHelperVariations.php:184' => self::FACTORY_HANDLER,
		'Unit/Forms/Inference/Fixtures/Rule/HandlerHelperVariations.php:190' => self::HANDLER_SENDER,
		'Unit/Forms/Inference/Fixtures/Rule/HandlerHelperVariations.php:210' => self::FACTORY_HANDLER,
		'Unit/Forms/Inference/Fixtures/Rule/HandlerHelperVariations.php:216' => self::HANDLER_SENDER,
		'Unit/Forms/Inference/Fixtures/Rule/HandlerHelperVariations.php:24' => self::FACTORY_HANDLER,
		'Unit/Forms/Inference/Fixtures/Rule/HandlerHelperVariations.php:30' => self::HANDLER_SENDER,
		'Unit/Forms/Inference/Fixtures/Rule/HandlerHelperVariations.php:55' => self::HANDLER_SENDER,
		'Unit/Forms/Inference/Fixtures/Rule/HandlerHelperVariations.php:81' => self::HANDLER_SENDER,
		'Unit/Forms/Inference/Fixtures/Rule/HandlerSenderEvents.php:30' => self::HANDLER_SENDER,
		'Unit/Forms/Inference/Fixtures/Rule/HandlerSenderEvents.php:35' => self::HANDLER_SENDER,
		'Unit/Forms/Inference/Fixtures/Rule/HandlerSenderEvents.php:40' => self::HANDLER_SENDER,
		'Unit/Forms/Inference/Fixtures/Rule/HandlerSenderEvents.php:45' => self::HANDLER_SENDER,
		'Unit/Forms/Inference/Fixtures/Rule/HandlerSenderEvents.php:80' => self::HANDLER_SENDER,
		'Unit/Forms/Inference/Fixtures/Rule/HelperParamTwoForms.php:53' => self::TRACED,
		'Unit/Forms/Inference/Fixtures/Rule/LoopAddReads.php:54' => self::TRACED,
		'Unit/Forms/Inference/Fixtures/Rule/ReadJudgeEdges.php:27' => self::COMPONENT_READ,
		'Unit/Forms/Inference/Fixtures/Rule/ReadJudgeEdges.php:28' => self::COMPONENT_READ,
		'Unit/Forms/Inference/Fixtures/Rule/ReadPointEffects.php:34' => self::TRACED,
		'Unit/Forms/Inference/Fixtures/Rule/ReadPointEffects.php:54' => self::TRACED,
		'Unit/Forms/Inference/Fixtures/Rule/ReadPointEffects.php:67' => self::TRACED,
		'Unit/Forms/Inference/Fixtures/Rule/ReadPointEffects.php:79' => self::TRACED,
		'Unit/Forms/Inference/Fixtures/Rule/ReadPointFilledForm.php:20' => self::TRACED,
		'Unit/Forms/Inference/Fixtures/Rule/ReplicatorRowRead.php:77' => self::COMPONENT_READ,
		'Unit/Forms/Inference/Fixtures/Rule/ReplicatorRowRead.php:78' => self::COMPONENT_READ,
		'Unit/Forms/Inference/Fixtures/Rule/ReplicatorRowRead.php:79' => self::COMPONENT_READ,
		'Unit/Forms/Inference/Fixtures/Rule/ReplicatorRowRead.php:80' => self::COMPONENT_READ,
		'Unit/Forms/Inference/Fixtures/Rule/ReplicatorRowRead.php:83' => self::COMPONENT_READ,
		'Unit/Forms/Inference/Fixtures/Rule/TracedLocalFormPositions.php:15' => self::TRACED,
		'Unit/Forms/Inference/Fixtures/Rule/TracedLocalFormPositions.php:59' => self::TRACED,
		'Unit/Forms/Inference/Fixtures/Rule/UnidentifiedArms.php:54' => self::TRACED,
		'Unit/Forms/Inference/Fixtures/Rule/UnknownAccess.php:51' => self::TRACED,
		'Unit/Forms/Inference/Fixtures/Rule/UnknownAccess.php:59' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/UnknownAccess.php:67' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/UnknownAccess.php:79' => self::TRACED,
		'Unit/Forms/Inference/Fixtures/Rule/closures-in-place-script.php:7' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Rule/global-forms.php:14' => self::TRACED,
		'Unit/Forms/Inference/Fixtures/Type/CallResultOffset.php:34' => self::TRACED,
		'Unit/Forms/Inference/Fixtures/Type/ChainedCallResults.php:18' => self::TRACED,
		'Unit/Forms/Inference/Fixtures/Type/ComponentTypesOnlyOffset.php:70' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Type/ComponentTypesOnlyOffset.php:78' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Type/Offset.php:156' => self::BUILDER,
		'Unit/Forms/Inference/Fixtures/Type/Offset.php:198' => self::BUILDER,
		// phpcs:enable SlevomatCodingStandard.Files.LineLength.LineTooLong
	];

	/**
	 * A handler read is certain only in the handler of a createComponent<Name>() factory; a name held on some paths
	 * only is possibly missing.
	 */
	public function testAHandlerReadIsCertainOnlyWhereTheShapeIsCompleteForTheObjectRead(): void
	{
		$fixture = 'Unit/Forms/Inference/Fixtures/Rule/HandlerContextExistence.php';
		$possibly = 'orisai.nette.component.possiblyNoSuchComponent';
		self::assertSame(
			[
				$fixture . ':118 ' . $possibly,
				$fixture . ':121 ' . $possibly,
				$fixture . ':136 ' . $possibly,
				$fixture . ':150 ' . $possibly,
				$fixture . ':164 ' . $possibly,
				$fixture . ':178 ' . $possibly,
				$fixture . ':192 ' . $possibly,
				$fixture . ':206 ' . $possibly,
				$fixture . ':220 ' . $possibly,
				$fixture . ':232 ' . $possibly,
				$fixture . ':253 ' . $possibly,
				$fixture . ':263 ' . $possibly,
				$fixture . ':264 orisai.nette.component.noSuchComponent',
			],
			$this->componentFindings([$fixture]),
		);
	}

	public function testEveryCertainMissingComponentHasAReasonItsShapeIsComplete(): void
	{
		$found = [];
		foreach ($this->componentFindings(
			['Unit/Forms/Component/Fixtures/DumpType', 'Unit/Forms/Inference/Fixtures'],
		) as $finding) {
			if (substr(
				$finding,
				-strlen(' orisai.nette.component.noSuchComponent'),
			) === ' orisai.nette.component.noSuchComponent') {
				$found[] = substr($finding, 0, -strlen(' orisai.nette.component.noSuchComponent'));
			}
		}

		$expected = array_keys(self::CERTAIN);
		sort($expected);
		self::assertSame($expected, $found);
	}

	/**
	 * @param list<string> $paths
	 * @return list<string>
	 */
	private function componentFindings(array $paths): array
	{
		if (VendorDirectory::name() !== 'vendor') {
			self::markTestSkipped('The findings are pinned for the primary dependency profile.');
		}

		$root = dirname(__DIR__, 4);
		$arguments = [];
		foreach ($paths as $path) {
			$arguments[] = $root . '/tests/' . $path;
		}

		$isolated = IsolatedPhpstanConfig::create($root . '/tests/Unit/Forms/Component/component-real.neon');
		try {
			$process = new Process(
				[
					PHP_BINARY,
					$root . '/' . VendorDirectory::name() . '/bin/phpstan',
					'analyse',
					'--no-progress',
					'--error-format=json',
					'--memory-limit=2048M',
					'-c',
					$isolated->getConfigPath(),
					...$arguments,
				],
				$root,
			);
			$process->setTimeout(600.0);
			$process->run();
			$result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
		} finally {
			$isolated->cleanup();
		}

		self::assertIsArray($result, $process->getErrorOutput());
		$found = [];
		foreach ($result['files'] as $file => $data) {
			$file = (string) preg_replace(
				'~ \\(in context of .*$~',
				'',
				str_replace($root . '/tests/', '', (string) $file),
			);
			foreach (is_array($data['messages']) ? $data['messages'] : [] as $message) {
				$identifier = $message['identifier'] ?? '';
				if (in_array($identifier, self::IDENTIFIERS, true)) {
					$found[] = $file . ':' . $message['line'] . ' ' . $identifier;
				}
			}
		}

		sort($found);

		return $found;
	}

}
