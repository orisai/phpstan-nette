<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\Api;

use Nette\Application\Response;
use RuntimeException;
use stdClass;

/**
 * @property PrecisionApiSecurityUser $user
 * @property stdClass $userEntity
 */
abstract class PrecisionApiSecuredPresenter extends PrecisionApiResourcePresenter
{

	public int $responses = 0;

	private PrecisionApiUserRepository $userRepository;

	/** @var stdClass */
	private $userEntity;

	public function injectSecured(PrecisionApiUserRepository $userRepository): void
	{
		$this->userRepository = $userRepository;
	}

	protected function startup(): void
	{
		parent::startup();
		$accessToken = null;
		try {
			$accessToken = $this->authentication->getAccessToken();
		} catch (RuntimeException $e) {
			$this->sendErrorResource(PrecisionApiException::unauthorized('Not signed in.', $e));
		}

		$user = $this->userRepository->getById($accessToken->getUserId());
		if (!$user) {
			$this->sendErrorResource(PrecisionApiException::notFound('No such user.'));
		}

		$this->userEntity = $user;
		$identity = $this->userRepository->createIdentityByEntity($user);
		$this->user->onLoggedIn[] = function () use ($user): void {
			$this->responses = (int) $user->id;
		};
		$this->user->login($identity);
	}

	public function sendResponse(Response $response): void
	{
		$this->saveUserStat(1.0);
		parent::sendResponse($response);
	}

	private function saveUserStat(float $time): void
	{
		$this->responses += (int) $time;
	}

}
