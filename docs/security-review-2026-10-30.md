# Security review — 30 October 2026

Scope: source inspection of application middleware, session configuration, public engagement endpoints, platform role middleware and authentication, image storage, representative school-scoped profile/homework controllers, mobile token expiry and offline service worker. This is a targeted review, not a complete penetration test or certification.

## Changes

- Dynamic HTML, platform sessions and visitor consent/enquiry endpoints now return private/no-store cache headers. Previously only the default school guard triggered this protection. This also reduces cached public CSRF-token problems.
- Production defaults to Secure session cookies when SESSION_SECURE_COOKIE is unspecified. Existing environment overrides still apply; production must use HTTPS.
- Shared image storage restricts uploads to recognized JPEG, PNG and WebP files, 8 MB maximum and 40 megapixels maximum. Caller-specific smaller limits remain in force. Existing GIF uploads now require conversion to a supported format. This checks detected MIME and image headers; it is not malware scanning or image re-encoding.
- Root and public Apache rewrite rules deny hidden paths except .well-known, and deny common executable script extensions under storage. These rules depend on the web server honoring .htaccess.

## Existing controls observed

Platform role checks and platform MFA flow; session regeneration on platform login; request throttles; CSRF-protected web routes; encrypted visitor IP; separate analytics and follow-up consent; representative school/profile/homework scope checks; expiring mobile tokens; service-worker cache restricted to a public shell allowlist.

## Remaining work and deployment limits

No tests, browser checks, dependency vulnerability scans, production HTTP probes or server configuration changes were performed. Full cross-school access coverage has not been established.

The existing CSP permits inline scripts and unsafe-eval for the current frontend/CDN setup. Removing these requires a separate frontend compatibility pass. Uploaded public profile images remain on the public disk: signed application URLs do not prevent direct access to a known public-storage URL. Moving personal images to private storage requires a storage migration and updating web/mobile consumers.

Before production rollout, confirm APP_ENV=production, APP_DEBUG=false, SESSION_SECURE_COOKIE=true, HTTPS and the effective .htaccess rules. Do not rotate APP_KEY as routine hardening: encrypted values depend on it. Keep database credentials limited to the application database; use separate backup/administrative credentials where supported. Do not use world-writable permissions. Inspect actual hosting permissions and backup access before changing them.

References consulted: https://laravel.com/framework/docs/13.x/session and https://httpd.apache.org/docs/2.4/howto/htaccess.html .
