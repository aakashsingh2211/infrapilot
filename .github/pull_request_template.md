## What does this change?

<!-- Describe the change and why it's needed. Link the issue: "Closes #123" -->

## How was it tested?

- [ ] `vendor/bin/phpunit` passes
- [ ] `vendor/bin/phpstan analyse` passes
- [ ] Manually tested in the browser / against an agent (describe)

## Checklist

- [ ] No new runtime dependencies (or discussed in an issue)
- [ ] SQL uses bound parameters; output escaped with `e()`; no inline JS/CSS
- [ ] New schema changes are in a new migration file
- [ ] Docs and `CHANGELOG.md` updated
- [ ] No real credentials, IPs or company data in code, tests or screenshots
