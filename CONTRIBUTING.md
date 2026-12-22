# Contributing

Thanks for your interest! Bug reports, ideas and pull requests are welcome.

## Before you start

For anything bigger than a small fix, [open an issue](https://github.com/anthonyhacart/podcast-studio/issues) first, so we agree on the idea before you spend time on it.

Set the project up with the [README](README.md#install). No API key is needed to work on it: the tests and the demo replay recorded API responses.

## Pull requests

- One subject per pull request, on a branch from `main`.
- `make qa` passes: coding standards (`make cs-fix` fixes them), PHPStan at its maximum level, and the tests. CI runs the same checks, and the browser tests of `make e2e`.
- New behaviour comes with tests, the errors included. No test calls a real API: use Symfony's `MockHttpClient`, or a cassette.
- Commit messages follow [Conventional Commits](https://www.conventionalcommits.org): `feat:`, `fix:`, `docs:`, `refactor:`, `chore:`.
- What a user can notice is added to the README and to the [changelog](CHANGELOG.md), under "Unreleased".

## Things to know

- **`Studio` holds the workflow.** The MCP tools and the pages of `/studio` both call it: a rule goes there, not in one of the two.
- **Cassettes replay the exact requests, in order.** Changing a prompt in `config/prompts/`, or what is sent to a model, means recording the cassettes that use it again. `make cassette` deletes and records them all, live: it needs the API keys and spends credits. Without keys, say so in the pull request.
- **No copy of unreleased upstream code.** When a feature needs something missing in Symfony AI, it is contributed there first.
