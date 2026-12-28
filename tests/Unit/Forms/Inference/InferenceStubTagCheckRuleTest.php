<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Support\Tag\StubTagCheckRule;
use OriPhpstan\Nette\Support\Tag\TagCheck;
use OriPhpstan\Nette\Support\Tag\TagFiles;
use PHPStan\Analyser\Error;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\StubTagCheck\AnyFileCollector;
use function array_keys;
use function array_map;
use function dirname;

/**
 * @extends InferenceRuleTest<StubTagCheckRule>
 */
final class InferenceStubTagCheckRuleTest extends InferenceRuleTest
{

	private const Namespace = 'Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\StubTagCheck\\';

	/** @return list<string> */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/phpstan-stub-tag-check.neon'];
	}

	/** @return StubTagCheckRule */
	protected function getRule(): Rule
	{
		$container = self::getContainer();
		$check = $container->getService('orisai.nette.tagCheck');
		$files = $container->getService('orisai.nette.tagFiles');
		self::assertInstanceOf(TagCheck::class, $check);
		self::assertInstanceOf(TagFiles::class, $files);

		return new StubTagCheckRule($check, $files, $container->getByType(ReflectionProvider::class), true);
	}

	protected function getCollectors(): array
	{
		return [new AnyFileCollector()];
	}

	public function testTheStubFilesOfTheLibraryAreNotCheckedInAProject(): void
	{
		$files = self::getContainer()->getService('orisai.nette.tagFiles');
		self::assertInstanceOf(TagFiles::class, $files);
		$broken = __DIR__ . '/Fixtures/Rule/StubTagCheck/broken.stub';

		self::assertSame([$broken], array_keys($files->getTaggedStubs(false)));
		self::assertContains(
			dirname(__DIR__, 4) . '/stubs/forms-control-value-types.stub',
			array_map('realpath', array_keys($files->getTaggedStubs(true))),
		);
	}

	public function testATagOfAStubFileIsReportedInTheStub(): void
	{
		$errors = $this->gatherAnalyserErrors([__DIR__ . '/Fixtures/Rule/StubTagCheck/VendorControl.php']);
		foreach ($errors as $error) {
			self::assertSame(__DIR__ . '/Fixtures/Rule/StubTagCheck/broken.stub', $error->getFile());
		}

		$control = self::Namespace . 'VendorControl';
		$container = self::Namespace . 'VendorContainer';
		self::assertSame([
			'46 orisai.nette.unknownTag Unknown PHPDoc tag @orisai-nette-form-red-type.',
			'10 orisai.nette.forms.malformed Malformed @orisai-nette-form-read-type on ' . $control . ': array<int is no'
				. ' type; the grammar is @orisai-nette-form-read-type <type> [of <bound>].',
			'10 orisai.nette.forms.malformed Malformed @orisai-nette-form-choice on ' . $control . ': it names no arity with'
				. ' a key type; the grammar is @orisai-nette-form-choice single|multi <keyType>.',
			'14 orisai.nette.forms.malformed Malformed @orisai-nette-form-modifier on ' . $control . '::optional(): bogus is'
				. ' neither nullable nor required; the grammar is @orisai-nette-form-modifier nullable|required.',
			'19 orisai.nette.forms.misplacedTag @orisai-nette-form-disabler has no effect: ' . $control . ' declares no'
				. ' method undeclared().',
			'29 orisai.nette.latte.genericRender @orisai-nette-latte-generic-render of ' . $control . '::hide() names'
				. ' $template of type string, which is not a Latte template.',
			'36 orisai.nette.forms.misplacedTag @orisai-nette-form-write-type has no effect: ' . $container . ' is no'
				. ' Nette\Forms\Control.',
			'40 orisai.nette.forms.unknownParameter @orisai-nette-form-adds names $phone, which is not a parameter of '
				. $container . '::addPhone().',
		], array_map(
			static fn (Error $error): string => $error->getLine() . ' ' . $error->getIdentifier() . ' '
				. $error->getMessage(),
			$errors,
		));
	}

}
