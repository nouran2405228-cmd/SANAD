<?php

declare(strict_types=1);

namespace Sanad\Tests;

use PDO;
use PHPUnit\Framework\TestCase;
use Sanad\Controllers\ChatbotController;
use Sanad\Controllers\CsrfGuard;
use Sanad\Controllers\SessionManager;
use Sanad\Models\ChatContextFactory;
use Sanad\Models\ChatContextStrategyInterface;
use Sanad\Models\ChatHistoryStoreInterface;
use Sanad\Models\ChatProviderException;
use Sanad\Models\DashboardException;
use Sanad\Models\DoctorContextStrategy;
use Sanad\Models\FallbackLLMProvider;
use Sanad\Models\GuestContextStrategy;
use Sanad\Models\LLMProviderInterface;
use Sanad\Models\LimitedRoleContextStrategy;
use Sanad\Models\PatientContextStrategy;
use Sanad\Models\UserRole;

final class ChatbotTestSession extends SessionManager
{
    public function start(): void
    {
    }
}

final class ChatbotTestCsrf extends CsrfGuard
{
    public function __construct(private readonly bool $valid)
    {
    }

    public function token(): string
    {
        return 'test-token';
    }

    public function isValid(?string $submitted): bool
    {
        return $this->valid && $submitted === 'test-token';
    }
}

final class ChatbotTestPdo extends PDO
{
    public function __construct()
    {
    }
}

final class ChatbotTestHistory implements ChatHistoryStoreInterface
{
    /** @var list<array{role:string,content:string}> */
    public array $turns = [];
    public array $saved = [];

    public function __construct()
    {
    }

    public function recentTurns(int $userId, int $limit = 12): array
    {
        return $this->turns;
    }

    public function saveTurn(int $userId, string $userMessage, string $assistantMessage): void
    {
        $this->saved = [$userId, $userMessage, $assistantMessage];
    }
}

final class ChatbotTestProvider implements LLMProviderInterface
{
    public int $calls = 0;

    public function __construct(private readonly string $reply = 'Hello from SANAD.')
    {
    }

    public function generateReply(string $systemPrompt, array $history, string $userMessage): string
    {
        $this->calls++;
        return $this->reply;
    }
}

final class ChatbotTestFailureProvider implements LLMProviderInterface
{
    public function generateReply(string $systemPrompt, array $history, string $userMessage): string
    {
        throw new ChatProviderException('Unavailable.');
    }
}

final class ChatbotTest extends TestCase
{
    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testContextFactoryRoutesEveryRoleToItsStrategy(): void
    {
        $factory = new ChatContextFactory();

        $this->assertInstanceOf(GuestContextStrategy::class, $factory->forRole(null));
        $this->assertInstanceOf(PatientContextStrategy::class, $factory->forRole(UserRole::Patient->value));
        $this->assertInstanceOf(DoctorContextStrategy::class, $factory->forRole(UserRole::Doctor->value));
        $this->assertInstanceOf(LimitedRoleContextStrategy::class, $factory->forRole(UserRole::Nurse->value));
        $this->assertInstanceOf(LimitedRoleContextStrategy::class, $factory->forRole(UserRole::Admin->value));

        try {
            $factory->forRole('UNKNOWN');
        } catch (DashboardException $exception) {
            $this->assertSame(403, $exception->getCode());
            return;
        }
        $this->fail('Unknown roles must not receive a context strategy.');
    }

    public function testFallbackProviderUsesNextProviderAfterFailure(): void
    {
        $fallback = new ChatbotTestProvider('Fallback response.');
        $provider = new FallbackLLMProvider(new ChatbotTestFailureProvider(), $fallback);

        $this->assertSame('Fallback response.', $provider->generateReply('system', [], 'question'));
        $this->assertSame(1, $fallback->calls);
    }

    public function testControllerRejectsInvalidCsrfAndOversizedMessages(): void
    {
        $_SESSION = ['user_id' => 12, 'role' => UserRole::Patient->value];
        $provider = new ChatbotTestProvider();
        $controller = $this->controller($provider, new ChatbotTestCsrf(false));

        $this->assertRejected(
            fn () => $controller->handle('POST', [], [
                'action' => 'message',
                'message' => 'Hello',
                'provider_consent' => '1',
                'csrf_token' => 'forged',
            ]),
            419
        );

        $controller = $this->controller($provider, new ChatbotTestCsrf(true));
        $this->assertRejected(
            fn () => $controller->handle('POST', [], [
                'action' => 'message',
                'message' => str_repeat('a', 1001),
                'provider_consent' => '1',
                'csrf_token' => 'test-token',
            ]),
            422
        );
        $this->assertSame(0, $provider->calls);
    }

    public function testControllerRequiresProviderConsentAndPersistsAuthenticatedTurn(): void
    {
        $_SESSION = ['user_id' => 12, 'role' => UserRole::Patient->value];
        $provider = new ChatbotTestProvider();
        $history = new ChatbotTestHistory();
        $controller = $this->controller($provider, new ChatbotTestCsrf(true), $history);

        $this->assertRejected(
            fn () => $controller->handle('POST', [], [
                'action' => 'message',
                'message' => 'Hello',
                'csrf_token' => 'test-token',
            ]),
            422
        );
        $this->assertSame(0, $provider->calls);

        $result = $controller->handle('POST', [], [
            'action' => 'message',
            'message' => '  Hello  ',
            'provider_consent' => '1',
            'csrf_token' => 'test-token',
        ]);
        $this->assertSame(['reply' => 'Hello from SANAD.'], $result);
        $this->assertSame([12, 'Hello', 'Hello from SANAD.'], $history->saved);
        $this->assertSame(1, $provider->calls);
    }

    public function testControllerAcceptsHospitalAdminSessionRole(): void
    {
        $_SESSION = ['user_id' => 34, 'role' => UserRole::Admin->value];
        $provider = new ChatbotTestProvider();
        $history = new ChatbotTestHistory();
        $controller = $this->controller($provider, new ChatbotTestCsrf(true), $history);

        $init = $controller->handle('GET', ['action' => 'init'], []);
        $this->assertSame('test-token', $init['csrf_token']);
        $this->assertFalse($init['context_consent_required']);

        $result = $controller->handle('POST', [], [
            'action' => 'message',
            'message' => 'Hello',
            'provider_consent' => '1',
            'csrf_token' => 'test-token',
        ]);

        $this->assertSame(['reply' => 'Hello from SANAD.'], $result);
        $this->assertSame([34, 'Hello', 'Hello from SANAD.'], $history->saved);
        $this->assertSame(1, $provider->calls);
    }

    private function controller(
        LLMProviderInterface $provider,
        CsrfGuard $csrf,
        ?ChatbotTestHistory $history = null
    ): ChatbotController {
        $contexts = new class extends ChatContextFactory {
            public function forRole(?string $role): ChatContextStrategyInterface
            {
                return new class implements ChatContextStrategyInterface {
                    public function buildContext(?int $userId, PDO $pdo): string
                    {
                        return 'Test context.';
                    }
                };
            }
        };

        return new ChatbotController(
            new ChatbotTestPdo(),
            $history ?? new ChatbotTestHistory(),
            $contexts,
            $provider,
            new ChatbotTestSession(),
            $csrf
        );
    }

    private function assertRejected(callable $action, int $status): void
    {
        try {
            $action();
        } catch (DashboardException $exception) {
            $this->assertSame($status, $exception->getCode());
            return;
        }

        $this->fail("Expected a DashboardException with status {$status}.");
    }
}
