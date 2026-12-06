# Forward-Only Migrations

- **Omit `down()`**: Write migrations with `up()` only. When `php artisan make:migration` generates a `down()` method, remove it before finishing.
- **Roll Forward to Revert**: To undo or adjust a deployed schema change, create a new forward-fix migration rather than relying on rollbacks.
- **Local Reset**: Use `php artisan migrate:fresh` instead of `migrate:rollback` or `migrate:refresh` when resetting the local database.
