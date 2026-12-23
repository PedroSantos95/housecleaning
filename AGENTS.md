# Working on Housecleaning

- Read README.md for setup and current scope. Keep changes small and test the user-visible workflow.
- Laravel owns permissions, data and points calculations. Derive household access from the authenticated user. Exercise cross-household denial in feature tests.
- Household records extend `HouseholdOwnedModel` and their policies extend `HouseholdOwnedPolicy`. Do not filter by household by hand or lift the scope to reach another household. The README section "Household data" has the steps.
- `Invitation::forLinkHolder()` is the only exception to the household scope, for a person who holds an invitation link. Keep invitation tokens out of logs, the database and test output.
- Removing a member sets `removed_at`. Never delete member rows, and use `activeMembers()` for people who take part now. A household always keeps its admin.
- A member may have no account. Never assume `$member->user` exists, and skip these members in emails and notifications. Names are unique among active members, so add, rename and remove members inside `$household->changeMembers()`.
- Use English identifiers and pt-PT interface copy through `lang/pt_PT.json`, with `__()` in PHP and `t()` in Vue. Use Vue, TypeScript, Inertia and existing UI components. Regenerate Wayfinder routes through the build.
- Points belong to household members, who may have no account. Copy points onto each record and compute totals as sums over records, never as stored counters.
- Add, rename and reactivate tasks inside `$household->changeTasks()`, because names are unique among active tasks. Tables that reference a task use `constrained()` without a delete rule, so a task with records cannot be deleted. The README section "Tasks" explains why.
- Create, decide and close points proposals inside `$household->changeTasks()`, and check that one is still open after taking the lock. Replace an open proposal with a new row, never edit its points. Only the admin decides. The README section "Proposals for the points" explains why.
- Create and remove completions only through `CompletionService`. Only the admin records for another member, through `CompletionPolicy::createForOthers()`. Ask `HouseholdTime::isMonthOpen()` whether a month still takes changes. Read due dates and points from `CompletionReport`. The README section "Completions" has the contract.
- `CompletionService::bonusOn()` is the only place that works out the bonus of an overdue task. `Completion::points` is the total and already includes `bonus_points`, so never add them.
- Read positions and leaders from `Leaderboard::standings()`, never from a stored position or a second ordering. It lists removed members in the months with their records. The README section "Leaderboard" has the rules.
- Read the prize of a month through `MonthlyPrize::present()` and set it only through `MonthlyPrizeController`, for this month or the next. Do not send the one of next month to anyone but the admin. The README section "Prizes" has the rules.
- Email members only through `$household->membersToRemind()` or an equal check for an account and a verified address. A new daily email saves its day under a unique index before sending, and its failures are logged with the member id only. The README section "Reminders" has the contract.
- Store times in UTC. Day and month boundaries follow the household timezone, Europe/Lisbon by default. Use `HouseholdTime` and `lib/dates` for them.
- Do not commit household data, keys or generated reports. Use synthetic fixtures in tests.
- Run the README checks before handoff. Report anything skipped. Never run destructive database resets against user data.
