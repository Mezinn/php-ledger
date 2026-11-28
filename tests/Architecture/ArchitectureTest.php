<?php

declare(strict_types=1);

use App\Shared\Domain\Exception\Conflict;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Exception\RuleViolation;

const CONTEXTS = ['App\Shared', 'App\Ledger', 'App\Escrow', 'App\Rates', 'App\Portfolio'];

arch('money never goes through a float')
    ->expect('App')
    ->not->toUse(['floatval', 'round', 'floor', 'ceil', 'fmod', 'intdiv', 'number_format', 'bcadd', 'bcsub', 'bcmul', 'bcdiv'])
    // The benchmark measures milliseconds, not money.
    ->ignoring('App\Benchmark');

arch('domain code knows nothing of the framework, the database or Redis')
    ->expect(array_map(static fn(string $context): string => $context . '\Domain', CONTEXTS))
    ->not->toUse(['Symfony\Component\HttpFoundation', 'Symfony\Component\Routing', 'Symfony\Component\Console', 'Doctrine', 'Predis']);

arch('application code knows nothing of the framework, the database or Redis')
    ->expect(array_map(static fn(string $context): string => $context . '\Application', CONTEXTS))
    ->not->toUse(['Symfony\Component\HttpFoundation', 'Symfony\Component\Routing', 'Symfony\Component\Console', 'Doctrine', 'Predis']);

arch('value objects, commands, views and handlers are immutable')
    ->expect(CONTEXTS)
    ->classes()
    ->toBeReadonly()
    ->ignoring([
        // Aggregates with state transitions, and objects that cache per process.
        'App\Ledger\Domain\Account',
        'App\Escrow\Domain\Hold',
        'App\Portfolio\Domain\Position',
        'App\Portfolio\Domain\Portfolio',
        'App\Shared\Infrastructure\Persistence\DbalCurrencies',
        'App\Ledger\Infrastructure\Persistence\DbalAccountRepository',
        // Static helpers and exceptions.
        'App\Shared\Infrastructure\Persistence\Row',
        'App\Shared\Infrastructure\Http\Json',
        'App\Ledger\Infrastructure\Http\LedgerJson',
        'App\Shared\Domain\Exception',
        'App\Ledger\Domain\Exception',
        'App\Escrow\Domain\Exception',
        'App\Rates\Domain\Exception',
        'App\Portfolio\Domain\Exception',
        'App\Shared\Application\RetryTransaction',
    ]);

it('gives every domain exception an HTTP meaning', function (): void {
    $root = dirname(__DIR__, 2) . '/src';

    foreach (glob($root . '/*/Domain/Exception/*.php') ?: [] as $file) {
        $class = 'App\\' . str_replace(['/', '.php'], ['\\', ''], mb_substr($file, mb_strlen($root) + 1));
        $reflection = new ReflectionClass($class);

        if ($reflection->isInterface()) {
            continue;
        }

        expect($reflection->implementsInterface(NotFound::class)
            || $reflection->implementsInterface(Conflict::class)
            || $reflection->implementsInterface(RuleViolation::class))
            ->toBeTrue($class . ' should implement NotFound, Conflict or RuleViolation');
    }
});
