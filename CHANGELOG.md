# Changelog

All notable changes to this project will be documented in this file.

## [1.0.1] - 2026-12-03

### Changed
- Removed serialized question/answer text from `data-wp-context` JSON and indexed rendered `.ifaq-item` DOM text in `view.js` during initialization and search.
- Removed the duplicate `.ifaq-static-heading` element so each question renders a single semantic button inside its heading across scripted and non-scripted views.
- Unified same-origin validation across the AJAX nonce bootstrap and REST vote controller using `Origin`, `Referer`, and `Sec-Fetch-Site` checks.
- Removed per-request MySQL `GET_LOCK` / `RELEASE_LOCK` calls from transient rate limiting, relying on InnoDB unique keys for duplicate-vote protection.
- Added an automated Playwright Chromium end-to-end job to GitHub Actions CI.
