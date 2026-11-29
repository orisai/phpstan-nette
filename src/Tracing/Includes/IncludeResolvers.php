<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Includes;

use function get_class;
use function serialize;
use function sha1;

// Every IncludeResolver service, asked in order; a site none answers is the unknown answer, today's exposure of the
// whole scope.
/**
 * @internal
 */
final class IncludeResolvers
{

	/** @var list<IncludeResolver> */
	private array $resolvers;

	/** @var array<string, IncludeAnswer> */
	private array $answers = [];

	private ?string $digest = null;

	/**
	 * @param list<IncludeResolver> $resolvers
	 */
	public function __construct(array $resolvers = [])
	{
		$this->resolvers = $resolvers;
	}

	public function answer(IncludeSite $site): IncludeAnswer
	{
		$key = $site->key();
		if (isset($this->answers[$key])) {
			return $this->answers[$key];
		}

		foreach ($this->resolvers as $resolver) {
			$answer = $resolver->resolve($site);
			if ($answer !== null) {
				return $this->answers[$key] = $answer;
			}
		}

		return $this->answers[$key] = IncludeAnswer::unknown();
	}

	public function digest(): string
	{
		if ($this->digest !== null) {
			return $this->digest;
		}

		$parts = [];
		foreach ($this->resolvers as $resolver) {
			$parts[] = [get_class($resolver), $resolver->fingerprint()];
		}

		return $this->digest = $parts === [] ? '' : sha1(serialize($parts));
	}

}
