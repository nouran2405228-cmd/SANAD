<?php

declare(strict_types=1);

namespace Sanad\Controllers;

use Sanad\Models\DuplicateUserException;
use Sanad\Models\RegistrationException;
use Sanad\Models\SignUpMessages;
use Sanad\Models\SignUpRequest;
use Sanad\Models\SignUpValidator;
use Sanad\Models\UserFactory;

/**
 * Coordinates the sign-up flow: CSRF check -> sanitise -> validate ->
 * UserFactory (transaction) -> session -> redirect target.
 * Returns plain arrays so it can be unit-tested without HTTP.
 */
class SignUpController
{
    public function __construct(
        private readonly SignUpValidator $validator,
        private readonly UserFactory $factory,
        private readonly SessionManager $session,
        private readonly CsrfGuard $csrf
    ) {
    }

    /**
     * @param array<string, mixed> $input Raw POST data
     * @return array{status: int, body: array<string, mixed>}
     */
    public function handle(string $method, array $input): array
    {
        $lang = ($input['lang'] ?? 'en') === 'ar' ? 'ar' : 'en';

        if ($method !== 'POST') {
            return $this->failure(405, 'method_not_allowed', $lang);
        }

        $token = isset($input['csrf_token']) && is_string($input['csrf_token']) ? $input['csrf_token'] : null;
        if (!$this->csrf->isValid($token)) {
            return $this->failure(403, 'csrf_invalid', $lang);
        }

        $request = SignUpRequest::fromInput($input);

        $errors = $this->validator->validate($request);
        if ($errors !== []) {
            return $this->validationFailure($errors, $lang, 422);
        }

        try {
            $user = $this->factory->create($request);
        } catch (DuplicateUserException) {
            return $this->validationFailure(['email' => 'email_taken'], $lang, 409);
        } catch (RegistrationException $exception) {
            $status = $exception->errorCode === 'server_error' ? 500 : 422;

            return $this->failure($status, $exception->errorCode, $lang);
        }

        if (!$user->isActive()) {
            // Staff / admin accounts wait for approval: no session, no redirect.
            return [
                'status' => 202,
                'body' => [
                    'success' => true,
                    'message' => SignUpMessages::get('success_pending', $lang),
                    'redirect' => null,
                ],
            ];
        }

        $this->session->loginUser($user);

        return [
            'status' => 201,
            'body' => [
                'success' => true,
                'message' => SignUpMessages::get('success_patient', $lang),
                'redirect' => $user->role->dashboard(),
                'session' => [
                    'name' => $user->fullName,
                    'role' => strtolower($user->role->value),
                ],
            ],
        ];
    }

    /**
     * @param array<string, string> $errors field => message code
     * @return array{status: int, body: array<string, mixed>}
     */
    private function validationFailure(array $errors, string $lang, int $status): array
    {
        $messages = array_map(
            static fn (string $code): string => SignUpMessages::get($code, $lang),
            $errors
        );

        return [
            'status' => $status,
            'body' => [
                'success' => false,
                'message' => (string) reset($messages),
                'errors' => $messages,
            ],
        ];
    }

    /** @return array{status: int, body: array<string, mixed>} */
    private function failure(int $status, string $code, string $lang): array
    {
        return [
            'status' => $status,
            'body' => [
                'success' => false,
                'message' => SignUpMessages::get($code, $lang),
                'errors' => [],
            ],
        ];
    }
}
