# TypeScript Guidelines

- **Module Section Ordering**: Order top-level `.ts` / `.svelte.ts` sections consistently: imports → types & interfaces → constants → module state → internal helpers → public exports → module-level side effects & event bindings (always last).
- **Hoisted Function Declarations**: Use `function` declarations for top-level helpers so state initializers above can reference them cleanly without initialization-order errors.
