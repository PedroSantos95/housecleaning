# Working on Housecleaning

- Read README.md for setup and current scope. Keep changes small and test the user-visible workflow.
- Laravel owns permissions, data and points calculations. Derive household access from the authenticated user. Exercise cross-household denial in feature tests.
- Use English identifiers and pt-PT interface copy through translation files. Use Vue, TypeScript, Inertia and existing UI components. Regenerate Wayfinder routes through the build.
- Points belong to household members, who may have no account. Copy points onto each record and compute totals as sums over records, never as stored counters.
- Store times in UTC. Day and month boundaries follow the household timezone, Europe/Lisbon by default.
- Do not commit household data, keys or generated reports. Use synthetic fixtures in tests.
- Run the README checks before handoff. Report anything skipped. Never run destructive database resets against user data.
