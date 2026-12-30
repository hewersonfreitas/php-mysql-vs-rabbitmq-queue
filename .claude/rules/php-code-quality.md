# PHP code quality

## Error handling
- Throw specific exceptions; catch specific first, generic last.
- Never catch silently. Log with context (ids, parameters) before rethrowing or handling.
- Keep retryable failures (connection, timeout) apart from permanent ones (invalid message).
- Never log credentials or tokens.

## Database
- Parameterized queries always; never concatenate input into SQL.
- Select only the columns needed; filter and paginate in the database.
- No queries inside loops; batch writes inside transactions.
- Index the columns used in `WHERE` and `ORDER BY`.

## Security
- Validate type, format and range of external input; prefer allowlists.
- Escape output for its context.

## Verification
- Check official documentation or vendor source before writing a setting, constant or option name from memory.
