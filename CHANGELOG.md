# Changelog

## Unreleased
- Fix: a `JsonRepeatable` / `JsonArray` nested in a `JsonRepeatable` row was saved as the raw request array: its row fields were skipped and its rules (and its children's) were not applied (PR #27).
- Fix: rows added on the form ignored the row fields' `->default()` (#35), on create and update forms.
- Fix: row fields whose key the row did not have yet were not submitted: an untouched new row was lost, and a Boolean ticked in a row was not saved (Nova's checkbox fires no native change event).
- Fix: row fields with arrow notation (`attributes->name`) showed empty on the form and detail page, and saving the form then cleared them (PR #23).
- Fix: `->readonly()` on a `JsonRepeatable` / `JsonArray` still showed "Add Row" and the delete buttons and left its rows editable (#22).
- Fix: `->fillUsing()` on a `JsonRepeatable` / `JsonArray` was ignored.
- Fix: row fields sat beside their labels in a 3/5-wide column at every nesting level, so nested inputs shrank to a few pixels (#24). Row fields are now stacked, full width and use Nova's compact padding.
- Docs: the big example uses Nova 5's own tabs (#17); row field options and limits are listed.
- Tests: PHPUnit against a test-only Nova stand-in in `tests/Fixtures/nova-stub` (the same tests also pass against Laravel Nova 5.12.3).

## 5.0.0 (unreleased)
- Requires Laravel Nova 5 and PHP 8.1+. Nova 4 users stay on 4.x.
- Assets are built with Vite against the globals Nova 5 provides (`LaravelNova`, `LaravelNovaUi`), like `laravel/nova-devtool`; the bundle no longer embeds a copy of Nova's JS (911 KB -> 12 KB).
- Fix: deleting a middle row removed the last row (#37, #38).
- Fix: `0` / `false` values in JsonRepeatable rows were shown as empty.
- Fix: duplicate `rows` data/computed key in both form fields (Vue warning).
