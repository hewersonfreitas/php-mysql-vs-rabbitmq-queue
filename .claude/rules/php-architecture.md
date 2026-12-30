# PHP architecture

- Dependencies only through the constructor, with promoted `readonly` properties. No service locators, static calls or globals.
- Depend on interfaces when there is more than one implementation or a test needs to replace it.
- Composition over inheritance.
- Persistence classes hold the SQL; business rules stay outside them.
- Infrastructure (broker client, database connection) is kept apart from business logic.
- Processing is idempotent: handling the same message twice gives the same result.
- Verify contracts with `instanceof`, never `method_exists()`.
