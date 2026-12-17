# Forward-Only & Schema-Only Migrations

- **Omit `down()`**: Write migrations with `up()` only. When `php artisan make:migration` generates a `down()` method, remove it before finishing.
- **Roll Forward to Revert**: To undo or adjust a deployed schema change, create a new forward-fix migration rather than relying on rollbacks.
- **Local Reset**: Use `php artisan migrate:fresh` instead of `migrate:rollback` or `migrate:refresh` when resetting the local database.
- **One Table per Migration**: Do not combine schema operations for different tables into the same migration file. Keep creating a new table and altering an existing table in separate migrations.
- **Schema-Only (No Data Migrations)**: Never run data migrations, backfills, or `INSERT`/`UPDATE` statements inside migration files.
- **Static Reference Data via Seeders**: Update static application data (such as levels, groups, vocabularies, translations, and sentence cloze questions) through idempotent Seeders (`VocabularySeeder`, `SentenceClozeSeeder`, etc.).
- **User Data via Console Commands**: When user-generated data (such as `users` or `learning_progress`) requires backfilling or transformation, create a dedicated Artisan Console command in `app/Console/Commands/` instead of putting it in a migration.
