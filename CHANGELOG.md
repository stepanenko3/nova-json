# Changelog

## 5.0.0 (unreleased)
- Requires Laravel Nova 5 and PHP 8.1+. Nova 4 users stay on 4.x.
- Assets are built with Vite against the globals Nova 5 provides (`LaravelNova`, `LaravelNovaUi`), like `laravel/nova-devtool`; the bundle no longer embeds a copy of Nova's JS (911 KB -> 12 KB).
- Fix: deleting a middle row removed the last row (#37, #38).
- Fix: `0` / `false` values in JsonRepeatable rows were shown as empty.
- Fix: duplicate `rows` data/computed key in both form fields (Vue warning).
