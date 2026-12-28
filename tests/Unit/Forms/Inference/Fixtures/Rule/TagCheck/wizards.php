<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagCheck;

/** @orisai-nette-form-wizard */
final class CheckedWizard
{

	public function createStep1(): void
	{
	}

}

/** @orisai-nette-form-wizard createPage */
final class NoStepWizard
{

	public function createStep1(): void
	{
	}

}

/** @orisai-nette-form-wizard */
abstract class AbstractWizard
{
}

/** @orisai-nette-form-wizard */
class ExtensibleWizard
{
}

/** @orisai-nette-form-wizard */
trait WizardTrait
{
}
