## System admin is not a team manager

`User::isSystemAdmin()` does **not** imply `manages($team)`. Prefer `manages($team)` (or lead checks) for booking create/update, attendance override/rollcall, debrief complete, and manager booking triage. Allow `isSystemAdmin() || manages($team)` only where product rules intentionally let admins act without membership (equipment sets, catalog give, members/roles, Manager bounce dashboard access without triage). Do not invent a helper that treats every admin as a manager.
