<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Invalidation\Fixtures;

use PhpParser\Node\Expr\StaticCall;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\DynamicStaticMethodReturnTypeExtension;
use PHPStan\Type\IntegerType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use function file_get_contents;
use function is_file;
use function trim;

// ScratchSetting::get() is typed by the word a data file holds, a dependency it declares through DependencyTracker:
// no PHP file names it.
final class SettingFileReturnTypeExtension implements DynamicStaticMethodReturnTypeExtension
{

	private string $file;

	public function __construct(string $file)
	{
		$this->file = $file;
	}

	public function getClass(): string
	{
		return 'ScratchSetting';
	}

	public function isStaticMethodSupported(MethodReflection $methodReflection): bool
	{
		return $methodReflection->getName() === 'get';
	}

	/**
	 * @param Scope&DependencyTracker $scope
	 */
	public function getTypeFromStaticMethodCall(
		MethodReflection $methodReflection,
		StaticCall $methodCall,
		Scope $scope
	): Type
	{
		$scope->trackFileDependency($this->file);
		$word = is_file($this->file) ? trim((string) file_get_contents($this->file)) : '';

		return $word === 'int' ? new IntegerType() : new StringType();
	}

}
