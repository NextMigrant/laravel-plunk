<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use NextMigrant\Plunk\Exceptions\PlunkException;
use NextMigrant\Plunk\PlunkManager;

function freshManager(): PlunkManager
{
    return new PlunkManager(config('plunk'));
}

beforeEach(function () {
    // Give the main client real retries so the tests show verify ignores them.
    config()->set('plunk.retry.times', 3);
    config()->set('plunk.retry.sleep', 0);
});

it('gives up on verify after one attempt on connection failure', function () {
    Http::fake(['*/v1/verify' => Factory::failedConnection()]);

    try {
        freshManager()->verifyEmail('user@example.com');
        $this->fail('Expected ConnectionException was not thrown.');
    } catch (ConnectionException) {
        // expected
    }

    Http::assertSentCount(1);
});

it('does not retry verify on server errors', function () {
    Http::fake(['*/v1/verify' => Http::response(['error' => 'Internal server error'], 500)]);

    try {
        freshManager()->verifyEmail('user@example.com');
        $this->fail('Expected PlunkException was not thrown.');
    } catch (PlunkException) {
        // expected
    }

    Http::assertSentCount(1);
});

it('honours the verify.retry_times config', function () {
    config()->set('plunk.verify.retry_times', 2);
    Http::fake(['*/v1/verify' => Factory::failedConnection()]);

    try {
        freshManager()->verifyEmail('user@example.com');
        $this->fail('Expected ConnectionException was not thrown.');
    } catch (ConnectionException) {
        // expected
    }

    Http::assertSentCount(2);
});

it('applies the verify timeout to the verify request only', function () {
    config()->set('plunk.timeout', 30);
    config()->set('plunk.verify.timeout', 3);

    $timeouts = [];

    Http::fake(function ($request, array $options) use (&$timeouts) {
        $path = parse_url($request->url(), PHP_URL_PATH);
        $timeouts[$path] = $options['timeout'] ?? null;

        return $path === '/v1/verify'
            ? Http::response(['success' => true, 'data' => ['email' => 'user@example.com', 'valid' => true]])
            : Http::response(['data' => []]);
    });

    $manager = freshManager();
    $manager->verifyEmail('user@example.com');
    $manager->contacts()->list();

    expect($timeouts['/v1/verify'])->toBe(3)
        ->and($timeouts['/contacts'])->toBe(30);
});

it('still retries other endpoints on connection failure', function () {
    Http::fake(['*/contacts*' => Factory::failedConnection()]);

    try {
        freshManager()->contacts()->list();
        $this->fail('Expected ConnectionException was not thrown.');
    } catch (ConnectionException) {
        // expected
    }

    Http::assertSentCount(3);
});

it('sends verify requests to the configured base URL', function () {
    config()->set('plunk.base_api_url', 'https://plunk.example.com');
    Http::fake(['*/v1/verify' => Http::response(['success' => true, 'data' => ['email' => 'user@example.com', 'valid' => true]])]);

    freshManager()->verifyEmail('user@example.com');

    Http::assertSent(fn ($request) => $request->url() === 'https://plunk.example.com/v1/verify');
});

it('falls back to the default base URL when none is configured', function () {
    Http::fake(['*/v1/verify' => Http::response(['success' => true, 'data' => ['email' => 'user@example.com', 'valid' => true]])]);

    (new PlunkManager(['secret_key' => 'sk_test_secret']))->verifyEmail('user@example.com');

    Http::assertSent(fn ($request) => $request->url() === PlunkManager::DEFAULT_BASE_URL.'/v1/verify');
});

it('normalises the verify timeout from the environment', function (mixed $configured, int $expected) {
    config()->set('plunk.verify.timeout', $configured);

    $timeout = null;

    Http::fake(function ($request, array $options) use (&$timeout) {
        $timeout = $options['timeout'] ?? null;

        return Http::response(['success' => true, 'data' => ['email' => 'user@example.com', 'valid' => true]]);
    });

    freshManager()->verifyEmail('user@example.com');

    expect($timeout)->toBe($expected);
})->with([
    'empty string' => ['', 3],
    'null' => [null, 3],
    'non-numeric' => ['abc', 3],
    'numeric string' => ['5', 5],
    'integer' => [7, 7],
    'fraction below one' => ['0.5', 1],
    'fraction above one' => ['2.5', 3],
    'zero' => ['0', 1],
    'negative' => ['-4', 1],
]);
