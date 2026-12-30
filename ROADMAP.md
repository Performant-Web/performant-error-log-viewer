# Roadmap

**v0.1** (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order (v0.1):** Milestone 1: `Lifecycle` and the lab (§12). Then the components of §9 in their listed order, each with the tests for the features it serves (§8): the logic before the screen that shows it. The admin screen, REST and WP-CLI follow the components they call. Copy diagnostics, the privacy tools, uninstall and the multisite suite come last. Anything in §6 Must never is tested in the same PR as the component it constrains.

**v0.2** (every row and feature marked **v0.2** in SPEC.md: F11, who called core on a fatal). v0.2 issues do not wait for a v0.1 release (Mike, 12-25).

**Build order (v0.2), after the v0.1 milestones:** 1. the `trace-core-fatal.log` fixture; 2. `Parse\CallerResolver` with `CallerResolverTest` (F11 lines on caller, none, cut at 200, Windows and custom folders); 3. `Group\Grouper` and `Group\Filter` read the caller (one group for two callers, "(via core)" in by-plugin and source filter); 4. `Admin\FilterBar` prints "Called from", and the "Copy for support" block adds the caller's folder name; 5. the extended Playwright and escaping tests, and the §10 budget check.

**v0.3** (F12, the own log through a removable must-use file; decided 2026-12-30, issue #124; `priority:3` banked work). **Build order (v0.3):** 1. the CI-matrix check that `ini_set( 'error_log' )` from a must-use file takes effect (SPEC §12); 2. `Setup\OwnLog` with `OwnLogTest` and `OwnLogRotationTest`; 3. the setup panel button and the two `admin_post` actions; 4. deactivate and uninstall cleanup; 5. `own-log.spec`. The planner files these issues.

**Next:** feedback from the first users, then any remaining **later** rows of the parity table, then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships).
