<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Dic\Inject;

use function implode;
use function in_array;
use function json_encode;
use function sort;
use function strlen;
use function strncmp;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

// What the compiled containers do with the inject members of objects of a class: the objects they create of the class
// or a subclass, each with the members set on it, and whether something sets every member anyway (a callInjects() the
// analysis sees reaching such an object, a presenter, an object the container does not create itself) or the
// containers are not known. A member is injected unless the containers create objects of the class and none of them
// gets it.
final class InjectAnswer
{

	public const UNSEEN = 'created by no container';

	public const CALL_INJECTS = 'callInjects()';

	private bool $assumed;

	private string $reason;

	/** @var list<array{string, string, list<string>}> */
	private array $sites;

	/**
	 * @param list<array{string, string, list<string>}> $sites the profile, the service or factory and the members set
	 */
	private function __construct(bool $assumed, string $reason, array $sites)
	{
		$this->assumed = $assumed;
		$this->reason = $reason;
		$this->sites = $sites;
	}

	public static function assumed(string $reason): self
	{
		return new self(true, $reason, []);
	}

	/**
	 * @param list<array{string, string, list<string>}> $sites
	 */
	public static function ofSites(array $sites): self
	{
		return $sites === [] ? self::assumed(self::UNSEEN) : new self(false, '', $sites);
	}

	// Whether the analysis takes the member as injected: unless the containers create objects of the class and none of
	// them gets the member. A member is a method's name in lower case or `$` and a property's name.
	public function isInjected(string $member): bool
	{
		if ($this->assumed) {
			return true;
		}

		foreach ($this->sites as [, , $members]) {
			if (in_array($member, $members, true)) {
				return true;
			}
		}

		return false;
	}

	// Whether no container creates an object of the class, so nothing tells whether the members are injected.
	public function isUnseen(): bool
	{
		return $this->assumed && $this->reason === self::UNSEEN;
	}

	// Whether a first-party callInjects() may be given an object of the class.
	public function isReachedByCallInjects(): bool
	{
		return $this->assumed && strncmp($this->reason, self::CALL_INJECTS, strlen(self::CALL_INJECTS)) === 0;
	}

	// Whether the answer rests on the containers' creations: not assumed for a reason of its own.
	public function isJudged(): bool
	{
		return !$this->assumed;
	}

	/**
	 * @return list<string> the profile and the service or factory of each creation not setting the member
	 */
	public function missingAt(string $member): array
	{
		$missing = [];
		foreach ($this->sites as [$profile, $label, $members]) {
			if (!in_array($member, $members, true)) {
				$missing[] = $label . ' (' . $profile . ')';
			}
		}

		sort($missing);

		return $missing;
	}

	public function value(): string
	{
		if ($this->assumed) {
			return 'assumed:' . $this->reason;
		}

		$sites = [];
		foreach ($this->sites as [$profile, $label, $members]) {
			sort($members);
			$sites[] = $profile . "\t" . $label . "\t" . implode(',', $members);
		}

		sort($sites);

		return json_encode($sites, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	}

}
