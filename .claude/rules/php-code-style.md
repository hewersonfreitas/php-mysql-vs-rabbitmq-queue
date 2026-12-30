# PHP code style

## Basics
- `declare(strict_types=1);` in every PHP file. PSR-12 and PSR-4.
- Type hints on every parameter and return value.
- Import classes at the top; no fully qualified names inside bodies or type hints.

## Flow control
- Early returns and guard clauses instead of nested conditionals.
- Validate type and contract at the top of a method, before expensive work.
- Strict comparisons (`===`, `!==`) and `in_array(..., true)`.
- `??` for fallbacks, `?->` for optional objects. Guard every nullable return before using it.
- Three or more branches that only return a value: use `match`.
- `empty()` for generic emptiness checks, unless `0` or `'0'` are valid values.
- One responsibility per method.

## Naming
- English, descriptive, no abbreviations, no underscores in class names.
- Forbidden generic names: `Helper`, `Manager`, `Processor`.
- Variables holding a table name end in `Table`, with a descriptive prefix: `$queueMessagesTable`.
- SQL table aliases are full snake_case words (`queue_message`), never single letters.

## Comments and docblocks
- Write a docblock only where it adds something the signature does not say: the type inside an array, a thrown exception, a non-obvious effect. At most one line of prose, plus the tags that add information.
- Preserve existing docblocks as they are.
- No inline comments that restate the code.
- Exception: every business decision or hardcoded threshold (retry count, delay, batch size, load-bearing order, rejected alternative) gets a comment stating the rule and why it exists.
