# Changelog

All notable changes to `laravel-plunk` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.1.1] - 2026-12-20

### Fixed
- An empty or non-numeric `PLUNK_VERIFY_TIMEOUT` made `Plunk::verifyEmail()` throw a `TypeError`. It now falls back to the 3-second default.
- A fractional or zero `PLUNK_VERIFY_TIMEOUT` (e.g. `0.5`) became a timeout of 0, which the HTTP client treats as no timeout. Fractions now round up to whole seconds, with a minimum of 1.

## [1.1.0] - 2026-12-20

### Changed
- `Plunk::verifyEmail()` now uses its own HTTP client that fails fast: a 3-second timeout and a single attempt by default, instead of the package-wide 30-second timeout with 3 tries. Configure it with the new `verify.timeout` (`PLUNK_VERIFY_TIMEOUT`) and `verify.retry_times` options. Other endpoints are unchanged.

## [1.0.0] - 2026-05-14

### Added
- Full Plunk API parity.
- Contacts, Events, and Transactional resources.
- Campaigns, Templates, and Segments resources.
- Typed exceptions (`AuthenticationException`, `BillingException`, `ConflictException`, `RateLimitException`, `ValidationException`).
- Automatic retries on rate limits (429) and server errors (5xx).
- Dual key support (`PLUNK_SECRET_KEY` and `PLUNK_PUBLIC_KEY`).
