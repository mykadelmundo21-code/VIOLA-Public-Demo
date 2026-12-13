# Security Review — Hostinger Shared Hosting

**Scope:** Application-layer security relevant to initial deployment on Hostinger shared web hosting, reviewed against `guidance_system_security_test_checklist.md`.

**Status:** Findings and deployment verification requirements only. No application code or deployment configuration was changed as part of this review.

## Findings

| # | Severity | File | Lines | Vulnerability | Confidence |
|---|----------|------|-------|---------------|------------|
| 1 | HIGH | `app/Http/Controllers/TeacherViolationController.php` | 139–160, 250–322 | Teacher student listing and violation creation filter enrollments by school year and active status but do not verify that the enrollment is assigned to the authenticated teacher. A teacher may be able to enumerate other teachers’ students and create violations for their enrollments. | 9/10 |
| 2 | MEDIUM | `config/sanctum.php`; `app/Http/Controllers/AuthController.php`; `frontend/src/pages/auth/Login.tsx` | 53; 71–74; 104–111 | Sanctum token expiration is unset, tokens are created without an expiry, and the frontend may persist them in local storage. A disclosed token may remain valid indefinitely unless revoked. | 8/10 |

## Additional checklist gap

`app/Http/Controllers/GuidanceAccountController.php` (lines 71–124) includes temporary passwords in credential emails, conflicting with the checklist’s password-handling requirement. Replace this flow with an expiring, single-use setup credential and test expiry and reuse behavior.

## Hostinger and operational verification still required

The repository does not establish the active Hostinger document root or file permissions, production environment values, HTTPS and allowed-origin configuration, security/cache headers, database exposure and privileges, shared-plan capabilities, backup/restore readiness, monitoring, approved data handling, or incident-response readiness. Verify these in staging and on the actual hosting configuration before launch. The example environment file is not proof of active production settings. Review the authorization-denial test matrix across all endpoints and confirm that queue/notification behavior works within the selected shared-hosting plan.

## Recommended implementation order

1. Enforce and test teacher-to-enrollment authorization in both the listing and violation-creation paths; block use with real student data until the tests pass.
2. Set a finite token lifetime and define/test expiry, logout, lost-device, offboarding, and password-change revocation behavior.
3. Replace emailed temporary passwords with a single-use, expiring setup flow.
4. Verify Hostinger deployment isolation, production settings, HTTPS, permissions, database controls, plan capabilities, rollback, and private media access in staging.
5. Complete the remaining authorization, logging/monitoring, dependency, backup/restore, privacy, and incident-response release gates.
