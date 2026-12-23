# Contributing to Fresh Bite

Thank you for contributing to Fresh Bite. Please follow these guidelines to keep the codebase maintainable and secure.

## Workflow

1. Pick an open issue or create one describing the bug, security fix, or enhancement.
2. Branch from `master` using a descriptive name:
   - `feat/<short-topic>`
   - `fix/<short-topic>`
   - `security/<short-topic>`
   - `docs/<short-topic>`
3. Keep commits focused and follow Conventional Commits (`feat:`, `fix:`, `security:`, `style:`, `docs:`, `test:`, `chore:`).
4. Never commit `.env` files, database credentials, or large binary artifacts.
5. Open a Pull Request targeting `master`, reference the linked issue (`Closes #<id>`), and ensure CI passes before merging.

## Security & Code Standards

- Use prepared statements (`mysqli::prepare` + `bind_param`) for all SQL queries.
- Escape all rendered data with `e()` (`htmlspecialchars` UTF-8).
- Include CSRF tokens (`Security::csrfToken()` / `Security::verifyCsrfToken()`) on state-changing forms.
- Run `composer lint` and `composer test` locally before opening a PR.
