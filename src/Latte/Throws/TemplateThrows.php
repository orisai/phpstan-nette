<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Throws;

use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Exceptions\ExceptionTypeResolver;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeUtils;
use PHPStan\Type\VerbosityLevel;
use Throwable;
use function sprintf;

/**
 * The findings of checked exceptions a template lets out, by PHPStan's own setting and its own decision on which are
 * checked.
 */
final class TemplateThrows
{

	public const IDENTIFIER = 'missingType.checkedException';

	private const ADVICE = 'Put it in {try}, catch the exception in the called code, or declare the exception unchecked.';

	private const SNIPPET = 'A {try} around the snippet does not count, as an AJAX request renders the snippet alone.';

	private ConfigurationGuard $guard;

	private ExceptionTypeResolver $exceptions;

	private RenderWays $ways;

	private LatteUniverse $universe;

	private bool $reported;

	/**
	 * @param bool $reported PHPStan's exceptions.check.missingCheckedExceptionInThrows
	 */
	public function __construct(
		ConfigurationGuard $guard,
		ExceptionTypeResolver $exceptions,
		RenderWays $ways,
		LatteUniverse $universe,
		bool $reported
	)
	{
		$this->guard = $guard;
		$this->exceptions = $exceptions;
		$this->ways = $ways;
		$this->universe = $universe;
		$this->reported = $reported;
	}

	public function areReported(): bool
	{
		return $this->reported && $this->guard->isLatteEnabled();
	}

	/**
	 * The findings of what a place outside every `{try}` of its own block throws.
	 *
	 * @param Scope&DependencyTracker $scope
	 * @param string $method the method of the compiled template the place is in
	 * @param string|null $origin what throws, null where the line says it
	 * @return array<string, IdentifierRuleError> by the exception
	 */
	public function findings(Type $thrown, int $line, string $method, Scope $scope, ?string $origin = null): array
	{
		$checked = [];
		foreach (TypeUtils::flattenTypes($thrown) as $type) {
			if ($type->isSuperTypeOf(new ObjectType(Throwable::class))->yes()) {
				continue;
			}

			foreach ($type->getObjectClassNames() as $class) {
				if ($this->exceptions->isCheckedException($class, $scope)) {
					$checked[$type->describe(VerbosityLevel::typeOnly())] = true;
				}
			}
		}

		if ($checked === []) {
			return [];
		}

		$template = $this->universe->relativePath($scope->getFile());
		if ($this->ways->areCaught($template, $method, $scope)) {
			return [];
		}

		$tip = $origin === null ? self::ADVICE : $origin . ' ' . self::ADVICE;
		if ($this->ways->isSnippet($template, $method, $scope)) {
			$tip .= ' ' . self::SNIPPET;
		}

		$findings = [];
		foreach ($checked as $exception => $_) {
			$findings[$exception] = RuleErrorBuilder::message(
				sprintf('Checked exception %s is thrown here and not caught in the template.', $exception),
			)
				->identifier(self::IDENTIFIER)
				->tip($tip)
				->line($line)
				->build();
		}

		return $findings;
	}

}
