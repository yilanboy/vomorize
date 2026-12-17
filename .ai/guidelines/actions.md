# Action Pattern

- **Single Responsibility & Flat Layout**: Keep application actions flat under `app/Actions/` (no nested subdirectories outside vendor-managed folders like `app/Actions/Fortify/`). Each action represents one focused, verb-named business operation (e.g., `GenerateIntroSession`, `SaveGroupQuizProgress`, `ForgetGroupVocabulariesCache`).
- **Single Public Entry Point (`handle()` Only)**: Every action class must expose only one public method — `handle(...)` (aside from `__construct()` for dependency injection). Never add extra public methods or public static utility methods onto an action; extract a separate action class or place domain helpers on the relevant model or DTO instead.
- **Readonly & Composable**: Declare action classes as `readonly class` and compose smaller actions via constructor injection rather than packing multi-mode branches into a single action.
- **Enforced by `ArchTest`**: Keep `tests/Feature/ArchTest.php` passing so every action under `App\Actions` stays strictly single-`handle()`.
