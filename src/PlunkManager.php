<?php

namespace NextMigrant\Plunk;

use Illuminate\Http\Client\ConnectionException;
use NextMigrant\Plunk\Data\EmailVerification;
use NextMigrant\Plunk\Exceptions\AuthenticationException;
use NextMigrant\Plunk\Exceptions\PlunkException;
use NextMigrant\Plunk\Resources\Campaigns;
use NextMigrant\Plunk\Resources\Contacts;
use NextMigrant\Plunk\Resources\Events;
use NextMigrant\Plunk\Resources\Segments;
use NextMigrant\Plunk\Resources\Templates;
use NextMigrant\Plunk\Resources\Transactional;

class PlunkManager
{
    /**
     * Used when the config array has no base_api_url (e.g. when the manager
     * is constructed directly instead of from the package config).
     */
    public const DEFAULT_BASE_URL = 'https://next-api.useplunk.com';

    protected readonly string $baseUrl;

    protected PlunkClient $client;

    protected ?PlunkClient $publicClient = null;

    protected ?PlunkClient $verifyClient = null;

    protected ?Contacts $contacts = null;

    protected ?Transactional $transactional = null;

    protected ?Events $events = null;

    protected ?Templates $templates = null;

    protected ?Campaigns $campaigns = null;

    protected ?Segments $segments = null;

    /**
     * @param  array<string, mixed>  $config
     *
     * @throws AuthenticationException
     */
    public function __construct(protected readonly array $config)
    {
        if (empty($this->config['secret_key'])) {
            throw new AuthenticationException(
                'Plunk secret key is not configured. Set PLUNK_SECRET_KEY in your .env file.'
            );
        }

        $this->baseUrl = $this->config['base_api_url'] ?? self::DEFAULT_BASE_URL;

        $this->client = new PlunkClient(
            baseUrl: $this->baseUrl,
            apiKey: $this->config['secret_key'],
            timeout: $this->config['timeout'] ?? 30,
            retryTimes: $this->config['retry']['times'] ?? 3,
            retrySleep: $this->config['retry']['sleep'] ?? 100,
        );

        // Build a separate client for the public key if configured.
        // Used by the Events resource for the /v1/track endpoint.
        if (! empty($this->config['public_key'])) {
            $this->publicClient = new PlunkClient(
                baseUrl: $this->baseUrl,
                apiKey: $this->config['public_key'],
                timeout: $this->config['timeout'] ?? 30,
                retryTimes: $this->config['retry']['times'] ?? 3,
                retrySleep: $this->config['retry']['sleep'] ?? 100,
            );
        }
    }

    /**
     * Access the Contacts resource for managing contacts.
     */
    public function contacts(): Contacts
    {
        return $this->contacts ??= new Contacts($this->client);
    }

    /**
     * Access the Transactional resource for sending emails.
     */
    public function transactional(): Transactional
    {
        return $this->transactional ??= new Transactional($this->client);
    }

    /**
     * Access the Templates resource for managing email templates.
     */
    public function templates(): Templates
    {
        return $this->templates ??= new Templates($this->client);
    }

    /**
     * Access the Campaigns resource for managing email campaigns.
     */
    public function campaigns(): Campaigns
    {
        return $this->campaigns ??= new Campaigns($this->client);
    }

    /**
     * Access the Segments resource for managing audience segments.
     */
    public function segments(): Segments
    {
        return $this->segments ??= new Segments($this->client);
    }

    /**
     * Access the Events resource for tracking events.
     *
     * Requires a public key (pk_*) — the /v1/track endpoint does not accept secret keys.
     *
     * @throws AuthenticationException
     */
    public function events(): Events
    {
        if (! $this->publicClient) {
            throw new AuthenticationException(
                'Plunk public key is required for event tracking. Set PLUNK_PUBLIC_KEY in your .env file.'
            );
        }

        return $this->events ??= new Events($this->publicClient);
    }

    /**
     * Verify an email address.
     *
     * Checks format, MX records, disposable domains, and performs typo detection.
     *
     * Uses a dedicated client with a short timeout and no retries by default
     * (see the `verify` config section), so a slow API fails fast instead of
     * holding up the request that is waiting on it.
     *
     * @throws PlunkException
     * @throws ConnectionException
     */
    public function verifyEmail(string $email): EmailVerification
    {
        $response = $this->verifyClient()->post('/v1/verify', [
            'email' => $email,
        ]);

        return EmailVerification::fromArray($response);
    }

    /**
     * Build (once) the fail-fast client used for email verification.
     */
    private function verifyClient(): PlunkClient
    {
        return $this->verifyClient ??= new PlunkClient(
            baseUrl: $this->baseUrl,
            apiKey: $this->config['secret_key'],
            timeout: $this->verifyTimeout(),
            retryTimes: $this->config['verify']['retry_times'] ?? 1,
            retrySleep: 0,
        );
    }

    /**
     * The verify timeout in whole seconds, at least 1.
     *
     * The value usually comes from PLUNK_VERIFY_TIMEOUT as a string. An empty
     * or non-numeric value falls back to the 3-second default, and fractions
     * round up, because a timeout of 0 means "wait forever" to the HTTP client.
     */
    private function verifyTimeout(): int
    {
        $timeout = $this->config['verify']['timeout'] ?? null;

        if (! is_numeric($timeout)) {
            return 3;
        }

        return max(1, (int) ceil((float) $timeout));
    }

    /**
     * Get the underlying HTTP client (for advanced usage).
     */
    public function getClient(): PlunkClient
    {
        return $this->client;
    }
}
