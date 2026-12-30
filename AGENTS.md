# Agent instructions

A plain PHP project comparing a MySQL table queue with RabbitMQ under the same workload.

## Rules

Read these before changing code. All three apply to every change.

- `.claude/rules/php-code-style.md`
- `.claude/rules/php-code-quality.md`
- `.claude/rules/php-architecture.md`

## Project constraints

- Plain PHP, no framework. Keep dependencies to the minimum the feature needs.
- Simplicity first: the owner must be able to explain every file. No class or layer that does not solve a visible problem.
- Code, comments, log messages and README in English.
- Behaviour is proven by tests. A claim that something works needs the command run and its output read.
- Performance numbers are only the measured ones, published with machine, volume, command and limitation.
- No real customer, employer or company data, names or code. All sample data is fictitious.
- No secrets in the repository. Local credentials come from environment variables, with an example file.
- Commit and push only when the owner asks. The repository stays private until the owner approves publishing.
